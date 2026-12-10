<?php

namespace App\Booking\Domain\Exception;

final class IncidentAlreadyResolved extends BookingConflict
{
    public function __construct()
    {
        parent::__construct('This incident is already resolved.');
    }
}
