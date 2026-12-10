<?php

namespace App\Booking\Domain\Exception;

use App\Booking\Domain\Enum\ReservationStatus;

/**
 * The customer may not open the locker with this reservation (unpaid, or not
 * in a status that gives access). Translated to HTTP 403.
 */
final class ReservationNotOpenable extends \DomainException
{
    public static function notPaid(): self
    {
        return new self('This reservation has not been paid: the locker cannot be opened.');
    }

    public static function status(ReservationStatus $status): self
    {
        return new self(sprintf('The locker cannot be opened for a reservation with status "%s".', $status->value));
    }
}
