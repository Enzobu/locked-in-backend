<?php

namespace App\Booking\Application\CloseReservation;

use App\Booking\Application\ReservationCloser;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Booking\Domain\Exception\ReservationAccessDenied;
use App\Booking\Domain\Exception\ReservationNotFound;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;

/**
 * Customer close of a reservation, at the server time (#75). The overtime of
 * an ACTIVE reservation is charged off session and the locker is freed (see
 * ReservationCloser).
 *
 * Idempotent: closing a reservation that is already COMPLETED returns it as
 * it is, without a new charge (double tap, network retry).
 */
final class CloseReservation
{
    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly ReservationCloser $closer,
    ) {
    }

    /**
     * @throws ReservationNotFound
     * @throws ReservationAccessDenied      when the reservation belongs to another customer
     * @throws InvalidReservationTransition when the reservation is not CONFIRMED, ACTIVE or COMPLETED
     */
    public function __invoke(CloseReservationCommand $command): CloseReservationResult
    {
        $reservation = $this->reservations->findById($command->reservationId)
            ?? throw new ReservationNotFound($command->reservationId);

        if (!$reservation->isOwnedBy($command->customer)) {
            throw new ReservationAccessDenied();
        }

        if ($reservation->getStatus() === ReservationStatus::COMPLETED) {
            return new CloseReservationResult($reservation, alreadyClosed: true);
        }

        $this->closer->close($reservation, new \DateTimeImmutable());

        return new CloseReservationResult($reservation);
    }
}
