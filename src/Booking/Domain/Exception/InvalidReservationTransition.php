<?php

namespace App\Booking\Domain\Exception;

use App\Booking\Domain\Enum\ReservationStatus;

final class InvalidReservationTransition extends BookingConflict
{
    public static function cannot(string $action, ReservationStatus $from): self
    {
        return new self(sprintf('Reservation cannot be %s from status "%s".', $action, $from->value));
    }
}
