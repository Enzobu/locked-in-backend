<?php

namespace App\Booking\Domain\Exception;

/**
 * The locker referenced by a booking request does not exist. Translated to HTTP 400.
 */
final class LockerNotFound extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Locker not found.');
    }
}
