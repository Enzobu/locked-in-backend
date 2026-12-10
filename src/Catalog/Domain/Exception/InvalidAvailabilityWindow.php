<?php

namespace App\Catalog\Domain\Exception;

/**
 * The time window of an availability search cannot be booked at all: wrong
 * order, start in the past or too far ahead (same rules as a booking), or
 * malformed (#94).
 */
final class InvalidAvailabilityWindow extends \DomainException
{
    public static function because(string $reason, ?\Throwable $previous = null): self
    {
        return new self($reason, 0, $previous);
    }
}
