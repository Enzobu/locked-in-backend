<?php

namespace App\Payment\Application\HandlePaymentEvent;

use App\Payment\Domain\Enum\PaymentFlow;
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
 *
 * Hardening (#82):
 * - a failed attempt (payment_intent.payment_failed) leaves the reservation
 *   PENDING: the customer can retry on the same payment until it expires;
 *   only a cancelled payment cancels the reservation;
 * - the amount and currency of a succeeded payment are checked against the
 *   reservation: a mismatching initial payment does not confirm it, it is
 *   cancelled and the payment refunded; a mismatching overtime payment is
 *   not marked paid. Both are logged as critical.
 */
final class HandlePaymentEvent
{
    public const PAYMENT_SUCCEEDED = 'payment_intent.succeeded';
    public const PAYMENT_FAILED = 'payment_intent.payment_failed';
    public const PAYMENT_CANCELED = 'payment_intent.canceled';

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

        // Without a known flow in the metadata, the payment is the booking when
        // it is the reservation's initial payment, the overtime otherwise.
        $flow = PaymentFlow::tryFrom($command->flow ?? '')
            ?? ($reservation->getPaymentIntentId() === $command->paymentId ? PaymentFlow::INITIAL : PaymentFlow::OVERTIME);
        $isInitial = $flow === PaymentFlow::INITIAL;

        if (!$this->isCurrentPayment($reservation, $command->paymentId, $isInitial)) {
            return true;
        }

        $status = PaymentStatus::fromProvider($command->paymentStatus);

        switch ($command->eventType) {
            case self::PAYMENT_SUCCEEDED:
                if (!$isInitial) {
                    if ($this->amountMatches($command, $reservation->getOvertimeAmountCents(), $reservation->getCurrency(), $reservation)) {
                        $reservation->updateOvertimePaymentStatus($status);
                        $this->reservations->save($reservation);
                    }
                    break;
                }

                if (!$this->amountMatches($command, $reservation->getPlannedAmountCents(), $reservation->getCurrency(), $reservation)) {
                    $this->rejectMismatchedPayment($reservation, $command->paymentId);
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
                if (!$isInitial) {
                    $reservation->updateOvertimePaymentStatus($status);
                } else {
                    // The customer can retry: the slot stays held until the expiry.
                    $reservation->recordFailedPaymentAttempt($status);
                }
                $this->reservations->save($reservation);
                break;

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
     * True when the event carries no amount (not sent by the provider), or the
     * expected amount and currency.
     */
    private function amountMatches(HandlePaymentEventCommand $command, int $expectedCents, string $expectedCurrency, Reservation $reservation): bool
    {
        $amountMatches = $command->amountCents === null || $command->amountCents === $expectedCents;
        $currencyMatches = $command->currency === null || strtolower($command->currency) === strtolower($expectedCurrency);
        if ($amountMatches && $currencyMatches) {
            return true;
        }

        $this->logger->critical('Payment {payment} of reservation {id}: received {amount} {currency}, expected {expected} {expectedCurrency}', [
            'payment' => $command->paymentId,
            'id' => $reservation->getId(),
            'amount' => $command->amountCents,
            'currency' => $command->currency,
            'expected' => $expectedCents,
            'expectedCurrency' => $expectedCurrency,
        ]);

        return false;
    }

    /**
     * The initial payment succeeded with another amount or currency than the
     * reservation's: the reservation is not confirmed. An unstarted
     * reservation is cancelled and the payment refunded.
     */
    private function rejectMismatchedPayment(Reservation $reservation, string $paymentId): void
    {
        if ($reservation->isPaid()) {
            return;
        }

        $reservation->failPayment(PaymentStatus::SUCCEEDED, new \DateTimeImmutable());
        $this->refundLatePayment($reservation, $paymentId);
        $this->lockerState->saveAndSync($reservation);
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
