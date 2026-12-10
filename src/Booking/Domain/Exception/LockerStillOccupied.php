<?php

namespace App\Booking\Domain\Exception;

/**
 * Another customer's reservation is still in use on the locker (their
 * belongings may be inside). Translated to HTTP 409.
 */
final class LockerStillOccupied extends BookingConflict
{
    public function __construct()
    {
        parent::__construct('The locker is still in use by a previous reservation.');
    }
}
