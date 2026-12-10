<?php

namespace App\Device\Domain\Enum;

/**
 * What a locker action asked the board to do. Only openings exist: a door
 * closes by hand.
 */
enum LockerActionType: string
{
    case OPEN = 'open';
}
