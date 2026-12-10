<?php

namespace App\Booking\Domain\Exception;

/**
 * The requested time window is not acceptable (order, minimum or maximum
 * duration). Translated to HTTP 422.
 */
final class InvalidBookingWindow extends \DomainException
{
    public static function endBeforeStart(): self
    {
        return new self('endsAt must be greater than startsAt.');
    }

    public static function tooShort(int $minMinutes): self
    {
        return new self(sprintf('Reservation is too short: minimum duration is %d minutes.', $minMinutes));
    }

    public static function tooLong(int $maxMinutes): self
    {
        return new self(sprintf('Reservation is too long: maximum duration is %d minutes.', $maxMinutes));
    }
}
