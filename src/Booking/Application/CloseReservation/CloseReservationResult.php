<?php

namespace App\Booking\Application\CloseReservation;

use App\Booking\Domain\Entity\Reservation;

final readonly class CloseReservationResult
{
    public function __construct(
        public Reservation $reservation,
        // True when overtime was due but the off-session charge could not be made.
        public bool $overtimeChargeFailed = false,
    ) {
    }
}
