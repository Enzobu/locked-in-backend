<?php

namespace App\Booking\Application\CancelReservation;

use App\Booking\Application\Audit\Actor;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Booking\Domain\Exception\ReservationNotFound;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;

/**
 * Customer cancellation (#76): refunds the customer when the cancellation
 * policy allows it, then frees the locker and confirms the cancellation to the
 * customer (email with the refund, push notification).
 *
 * Cancellation policy (CancellationPolicy):
 * - PENDING (not paid): the payment is cancelled at the provider, nothing to refund;
 * - CONFIRMED, before startsAt: full refund (of what is left, after a partial
 *   refund by the back office);
 * - CONFIRMED, from startsAt (slot started, locker never opened): no refund;
 * - ACTIVE (locker opened): cannot be cancelled, the customer closes it.
 */
final class CancelReservation
{
    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly ReservationCanceller $canceller,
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

        return $this->canceller->cancel(
            $reservation,
            CancellationRefund::policy(),
            Actor::customer($command->customer),
            null,
            new \DateTimeImmutable(),
        );
    }
}
