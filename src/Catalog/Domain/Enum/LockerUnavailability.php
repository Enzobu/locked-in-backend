<?php

namespace App\Catalog\Domain\Enum;

/**
 * Why a locker cannot be booked over a time window (#94).
 */
enum LockerUnavailability: string
{
    /** Another reservation holds an overlapping slot. */
    case BOOKED = 'booked';

    /** Out of order or offline. */
    case OUT_OF_SERVICE = 'out_of_service';

    /** The duration of the window is outside the bounds of the bay. */
    case DURATION_NOT_ALLOWED = 'duration_not_allowed';
}
