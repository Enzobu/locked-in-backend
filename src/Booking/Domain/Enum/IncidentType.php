<?php

namespace App\Booking\Domain\Enum;

/**
 * Problem reported by a customer on a reservation (#99).
 */
enum IncidentType: string
{
    // The door does not open (offline board, failure): the customer cannot
    // drop or collect their belongings.
    case LOCKER_WONT_OPEN = 'locker_wont_open';
    case DOOR_WONT_CLOSE = 'door_wont_close';
    case LOCKER_DAMAGED = 'locker_damaged';
    case OTHER = 'other';
}
