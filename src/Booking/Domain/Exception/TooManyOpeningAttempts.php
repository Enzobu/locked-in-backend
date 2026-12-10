<?php

namespace App\Booking\Domain\Exception;

/**
 * Too many opening attempts by the customer or on the locker.
 * Translated to HTTP 429.
 */
final class TooManyOpeningAttempts extends \DomainException
{
    public function __construct(public readonly \DateTimeImmutable $retryAfter)
    {
        parent::__construct('Too many opening attempts. Please try again later.');
    }
}
