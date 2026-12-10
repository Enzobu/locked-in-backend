<?php

namespace App\Booking\Domain\Exception;

/**
 * The reservation belongs to another customer. Translated to HTTP 403.
 */
final class ReservationAccessDenied extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Forbidden reservation access.');
    }
}
