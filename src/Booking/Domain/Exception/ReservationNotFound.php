<?php

namespace App\Booking\Domain\Exception;

/**
 * Unknown reservation, or one that belongs to another customer when its
 * existence must not be revealed. Translated to HTTP 404.
 */
final class ReservationNotFound extends \DomainException
{
    public function __construct(public readonly int $reservationId)
    {
        parent::__construct('Not Found');
    }
}
