<?php

namespace App\Booking\Domain\Exception;

/**
 * An incident can only be reported on a reservation that is paid and not
 * over (CONFIRMED or ACTIVE), or that ended less than a day ago.
 */
final class IncidentNotReportable extends BookingConflict
{
    public function __construct()
    {
        parent::__construct('An incident can only be reported on a paid reservation that is in progress, upcoming, or ended less than 24 hours ago.');
    }
}
