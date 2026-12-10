<?php

namespace App\Booking\Domain\Enum;

/**
 * Reminders sent while an ACTIVE reservation comes to its end (#93), in the
 * order they are sent. Reservation::getLastReminder() keeps the last one, so
 * a reminder is never sent twice.
 */
enum ReservationReminder: string
{
    case NONE = 'none';
    // A few minutes before endsAt: the customer can still come back in time.
    case ENDING_SOON = 'ending_soon';
    // At endsAt: the grace period starts.
    case ENDED = 'ended';
    // At the end of the grace period: the overtime is now charged.
    case OVERTIME = 'overtime';

    public function rank(): int
    {
        return match ($this) {
            self::NONE => 0,
            self::ENDING_SOON => 1,
            self::ENDED => 2,
            self::OVERTIME => 3,
        };
    }

    public function isAfter(self $other): bool
    {
        return $this->rank() > $other->rank();
    }
}
