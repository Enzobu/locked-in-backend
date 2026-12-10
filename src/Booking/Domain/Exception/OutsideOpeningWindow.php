<?php

namespace App\Booking\Domain\Exception;

/**
 * The reservation gives access to the locker, but not at this time.
 * Translated to HTTP 409.
 */
final class OutsideOpeningWindow extends BookingConflict
{
    public static function tooEarly(\DateTimeImmutable $opensAt): self
    {
        return new self(sprintf('The locker can only be opened from %s.', $opensAt->format(\DateTimeInterface::ATOM)));
    }

    public static function ended(\DateTimeImmutable $endedAt): self
    {
        return new self(sprintf('The reservation ended at %s: the locker can no longer be opened.', $endedAt->format(\DateTimeInterface::ATOM)));
    }
}
