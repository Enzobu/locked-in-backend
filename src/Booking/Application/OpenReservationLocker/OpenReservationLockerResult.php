<?php

namespace App\Booking\Application\OpenReservationLocker;

use App\Booking\Domain\Entity\Reservation;
use App\Device\Domain\Port\LockerCommandResult;

final readonly class OpenReservationLockerResult
{
    public function __construct(
        public Reservation $reservation,
        // What the device answered: a failure or a timeout is an outcome, not an exception.
        public LockerCommandResult $command,
    ) {
    }
}
