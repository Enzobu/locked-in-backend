<?php

namespace App\Booking\Domain\Enum;

/**
 * How an incident was resolved (#99).
 */
enum IncidentResolution: string
{
    // The reservation was moved to another locker of the bay.
    case REASSIGNED = 'reassigned';
    // The customer was refunded (in full or in part).
    case REFUNDED = 'refunded';
    // The reservation was extended free of charge.
    case EXTENDED = 'extended';
    // The support opened the door remotely (admin locker opening, #89).
    case REMOTE_OPENED = 'remote_opened';
    // Nothing to do (the locker works, report not confirmed), with a note.
    case NO_ACTION = 'no_action';
}
