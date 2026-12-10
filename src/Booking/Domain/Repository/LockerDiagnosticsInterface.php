<?php

namespace App\Booking\Domain\Repository;

use App\Booking\Domain\Entity\Reservation;

/**
 * What the platform knows about the locker of a reservation, read from the
 * Device module (#99, #72): board presence, opening attempts of the
 * reservation, recent door events.
 */
interface LockerDiagnosticsInterface
{
    public function diagnose(Reservation $reservation, \DateTimeImmutable $now): LockerDiagnostics;
}
