<?php

namespace App\Payment\Application\HandlePaymentEvent;

use App\Booking\Application\LockerStateService;
use App\Booking\Application\Notification\ReservationNotifier;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PaymentGatewayInterface;
use Psr\Log\LoggerInterface;

/**
 * Applies a payment event to the reservation it pays: confirms or cancels the
 * reservation (initial payment) or updates the overtime charge status.
 *
 * Idempotent: the provider retries events, and replaying one changes nothing.
 * Event types other than the payment intent lifecycle ones are ignored, as
 * are events of a payment the reservation no longer uses (an older overtime
 * charge, for instance).
 *
 * A payment that succeeds after its reservation was cancelled or expired (the
 * customer paid while the slot was being released) is refunded at once.
 *
 * The customer is notified of the confirmation (email with the receipt, push)
 * and of the refund of a late payment (email), once.
 */
final class HandlePaymentEvent
{
    public const PAYMENT_SUCCEEDED = 'payment_intent.succeeded';
    public const PAYMENT_FAILED = 'payment_intent.payment_failed';
    public const PAYMENT_CANCELED = 'payment_intent.canceled';

    private const FLOW_INITIAL = 'initial';

    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly LockerStateService $lockerState,
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly ReservationNotifier $notifier,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return bool false when no reservation matches the payment
     */
    public function __invoke(HandlePaymentEventCommand $command): bool
    {
        $reservation = $this->findReservation($command);
        if ($reservation === null) {
            return false;
        }

        $flow = $command->flow ?? '';
        if ($flow === '') {
            $flow = $reservation->getPaymentIntentId() === $command->paymentId ? self::FLOW_INITIAL : 'overtime';
        }
        $isInitial = $flow === self::FLOW_INITIAL;

        if (!$this->isCurrentPayment($reservation, $command->paymentId, $isInitial)) {
            return true;
        }

        $status = PaymentStatus::fromProvider($command->paymentStatus);

        switch ($command->eventType) {
            case self::PAYMENT_SUCCEEDED:
                if (!$isInitial) {
                    $reservation->updateOvertimePaymentStatus($status);
                    $this->reservations->save($reservation);
                    break;
                }

                $wasPaid = $reservation->isPaid();
                $wasPending = $reservation->getStatus() === ReservationStatus::PENDING;
                $reservation->recordPaymentMethod($command->paymentMethodId);
                if ($reservation->getPaymentIntentId() === null) {
                    $reservation->recordPayment($command->paymentId, $reservation->getPaymentStatus());
                }

                if ($reservation->confirmPayment()) {
                    $this->lockerState->saveAndSync($reservation);
                    // Only the first confirmation: a replayed event sends nothing.
                    if ($wasPending) {
                        $this->notifier->reservationConfirmed($reservation);
                    }
                } elseif (!$wasPaid) {
                    $this->refundLatePayment($reservation, $command->paymentId);
                }
                break;

            case self::PAYMENT_FAILED:
            case self::PAYMENT_CANCELED:
                if (!$isInitial) {
                    $reservation->updateOvertimePaymentStatus($status);
                    $this->reservations->save($reservation);
                } else {
                    $reservation->failPayment($status, new \DateTimeImmutable());
                    $this->lockerState->saveAndSync($reservation);
                }
                break;
        }

        return true;
    }

    private function isCurrentPayment(Reservation $reservation, string $paymentId, bool $isInitial): bool
    {
        if ($isInitial) {
            return $reservation->getPaymentIntentId() === null || $reservation->getPaymentIntentId() === $paymentId;
        }

        return $reservation->getOvertimePaymentIntentId() === $paymentId;
    }

    /**
     * The payment succeeded after the reservation was cancelled or expired:
     * the slot is gone, the customer is refunded in full.
     */
    private function refundLatePayment(Reservation $reservation, string $paymentId): void
    {
        if (!in_array($reservation->getStatus(), [ReservationStatus::CANCELLED, ReservationStatus::EXPIRED], true)
            || $reservation->isRefundRequested()) {
            return;
        }

        $reservation->recordPayment($paymentId, PaymentStatus::SUCCEEDED);

        try {
            $refund = $this->paymentGateway->refund($paymentId, 'refund-'.$reservation->getId());
            $reservation->recordRefund(
                $refund->status,
                $refund->id,
                $refund->amountCents > 0 ? $refund->amountCents : $reservation->getPlannedAmountCents(),
            );
        } catch (PaymentGatewayFailure $e) {
            $this->logger->error('Refund of the late payment of reservation {id} failed: {error}', [
                'id' => $reservation->getId(),
                'error' => $e->getMessage(),
            ]);
            $reservation->recordRefund(RefundStatus::FAILED);
        }

        $this->reservations->save($reservation);

        if ($reservation->getRefundStatus() !== RefundStatus::FAILED) {
            $this->notifier->latePaymentRefunded($reservation);
        }
    }

    private function findReservation(HandlePaymentEventCommand $command): ?Reservation
    {
        if ($command->reservationId !== null && $command->reservationId > 0) {
            $reservation = $this->reservations->findById($command->reservationId);
            if ($reservation !== null) {
                return $reservation;
            }
        }

        return $this->reservations->findOneByPaymentId($command->paymentId);
    }
}
