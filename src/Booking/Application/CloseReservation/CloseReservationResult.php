<?php

namespace App\Booking\Application\CloseReservation;

use App\Booking\Domain\Entity\Reservation;

final readonly class CloseReservationResult
{
    public function __construct(
        public Reservation $reservation,
        // True when the reservation was already COMPLETED: nothing was done.
        public bool $alreadyClosed = false,
    ) {
    }
}
