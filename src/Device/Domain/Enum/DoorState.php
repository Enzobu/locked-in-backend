<?php

declare(strict_types=1);

namespace App\Device\Domain\Enum;

/**
 * Last door state reported by the board (#89, from the door events and
 * heartbeats of #72). UNKNOWN until the board reports it, and again after
 * the locker is wired to another door.
 */
enum DoorState: string
{
    case OPEN = 'open';
    case CLOSED = 'closed';
    case UNKNOWN = 'unknown';
}
