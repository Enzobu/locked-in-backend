<?php

namespace App\Booking\Domain\Exception;

/**
 * A free extension that is not possible: the locker is booked by someone
 * else on the extended window.
 */
final class InvalidExtension extends BookingConflict
{
    public function __construct()
    {
        parent::__construct('The locker is booked by another reservation on the extended window.');
    }
}
