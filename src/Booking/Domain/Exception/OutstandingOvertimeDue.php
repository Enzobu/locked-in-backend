<?php

namespace App\Booking\Domain\Exception;

/**
 * The customer has an unpaid overtime on a closed reservation: no new
 * reservation until it is settled (#75). Translated to HTTP 402.
 */
final class OutstandingOvertimeDue extends \DomainException
{
    public function __construct()
    {
        parent::__construct('An overtime charge is still unpaid: settle it with POST /api/reservations/{id}/overtime-payment before booking again.');
    }
}
