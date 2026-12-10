<?php

namespace App\Booking\Application\CancelReservation;

use App\Booking\Application\LockerStateService;
use App\Booking\Application\Notification\ReservationNotifier;
use App\Booking\Application\PendingPaymentCanceller;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Booking\Domain\Exception\ReservationNotFound;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PaymentGatewayInterface;
use Psr\Log\LoggerInterface;

/**
 * Customer cancellation (#76): refunds the customer when the cancellation
 * policy allows it, then frees the locker and confirms the cancellation to the
 * customer (email with the refund, push notification).
 *
 * Cancellation policy:
 * - PENDING (not paid): the payment is cancelled at the provider, nothing to refund;
 * - CONFIRMED, before startsAt: full refund;
 * - CONFIRMED, from startsAt (slot started, locker never opened): no refund;
 * - ACTIVE (locker opened): cannot be cancelled, the customer closes it.
 */
final class CancelReservation
{
    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly PendingPaymentCanceller $paymentCanceller,
        private readonly LockerStateService $lockerState,
        private readonly ReservationNotifier $notifier,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @throws ReservationNotFound          when the reservation does not exist or belongs to another customer
     * @throws InvalidReservationTransition when the reservation is not PENDING or CONFIRMED
     */
    public function __invoke(CancelReservationCommand $command): Reservation
    {
        $reservation = $this->reservations->findById($command->reservationId);
        if ($reservation === null || !$reservation->isOwnedBy($command->customer)) {
            throw new ReservationNotFound($command->reservationId);
        }

        $now = new \DateTimeImmutable();

        // Checked before refunding so an illegal cancellation never triggers a refund.
        if (!in_array($reservation->getStatus(), Reservation::CANCELLABLE_STATUSES, true)) {
            throw InvalidReservationTransition::cannot('cancelled', $reservation->getStatus());
        }

        // A payment that succeeded just before the cancellation is refunded
        // like any paid reservation; a later success is refunded by the webhook.
        if ($reservation->getStatus() === ReservationStatus::PENDING
            && $this->paymentCanceller->cancel($reservation) === PaymentStatus::SUCCEEDED) {
            $reservation->confirmPayment();
        }

        $this->refundIfApplicable($reservation, $now);
        $reservation->cancel($now);

        $this->lockerState->saveAndSync($reservation, $now);
        $this->notifier->reservationCancelled($reservation);

        return $reservation;
    }

    private function refundIfApplicable(Reservation $reservation, \DateTimeImmutable $now): void
    {
        if (!$reservation->isPaid()) {
            $reservation->recordRefund(RefundStatus::NONE);

            return;
        }

        if ($reservation->getStartsAt() !== null && $now >= $reservation->getStartsAt()) {
            $reservation->recordRefund(RefundStatus::NOT_APPLICABLE);

            return;
        }

        try {
            $refund = $this->paymentGateway->refund((string) $reservation->getPaymentIntentId(), 'refund-'.$reservation->getId());
            $reservation->recordRefund(
                $refund->status,
                $refund->id,
                $refund->amountCents > 0 ? $refund->amountCents : $reservation->getPlannedAmountCents(),
            );
        } catch (PaymentGatewayFailure $e) {
            $this->logger->error('Refund failed for reservation {id}: {error}', [
                'id' => $reservation->getId(),
                'error' => $e->getMessage(),
            ]);
            $reservation->recordRefund(RefundStatus::FAILED);
        }
    }
}
