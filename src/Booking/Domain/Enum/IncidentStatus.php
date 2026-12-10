<?php

namespace App\Booking\Domain\Enum;

/**
 * Handling of an incident (#99): reported (OPEN), taken in charge by the
 * support (ACKNOWLEDGED), then RESOLVED with a resolution.
 */
enum IncidentStatus: string
{
    case OPEN = 'open';
    case ACKNOWLEDGED = 'acknowledged';
    case RESOLVED = 'resolved';

    /**
     * @return list<self>
     */
    public static function unresolved(): array
    {
        return [self::OPEN, self::ACKNOWLEDGED];
    }
}
