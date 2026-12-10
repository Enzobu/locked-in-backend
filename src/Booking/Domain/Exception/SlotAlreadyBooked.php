<?php

namespace App\Booking\Domain\Exception;

final class SlotAlreadyBooked extends BookingConflict
{
    public function __construct()
    {
        parent::__construct('This locker is already booked for the selected time slot.');
    }
}
