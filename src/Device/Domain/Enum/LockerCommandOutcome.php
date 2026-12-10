<?php

declare(strict_types=1);

namespace App\Device\Domain\Enum;

/**
 * Business outcome of a command sent to a locker device. Carries no HTTP
 * notion: the API layer decides which status code each outcome maps to.
 */
enum LockerCommandOutcome: string
{
    case OPENED = 'opened';
    case ALREADY_OPEN = 'already_open';
    case FAILED = 'failed';
    case TIMEOUT = 'timeout';

    public function isSuccessful(): bool
    {
        return $this === self::OPENED || $this === self::ALREADY_OPEN;
    }
}
