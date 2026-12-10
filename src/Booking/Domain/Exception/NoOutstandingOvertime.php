<?php

namespace App\Booking\Domain\Exception;

/**
 * The reservation has no unpaid overtime to settle. Translated to HTTP 409.
 */
final class NoOutstandingOvertime extends BookingConflict
{
    public function __construct()
    {
        parent::__construct('This reservation has no unpaid overtime.');
    }
}
