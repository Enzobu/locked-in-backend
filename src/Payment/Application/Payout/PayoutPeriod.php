<?php

namespace App\Payment\Application\Payout;

use App\Shared\Domain\Time\Utc;

/**
 * A calendar month in the display time zone (#98), and its bounds as UTC
 * instants, the time zone of the database (#85). The bounds follow the
 * changes of time: March in Paris runs from 02-28T23:00Z to 03-31T22:00Z.
 */
final readonly class PayoutPeriod
{
    private function __construct(
        // First day of the month, and of the next one (dates).
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $end,
        // The same bounds as instants, for the queries.
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $to,
    ) {
    }

    public static function month(\DateTimeImmutable $anyDayOfTheMonth, \DateTimeZone $timezone): self
    {
        $start = new \DateTimeImmutable($anyDayOfTheMonth->setTimezone($timezone)->format('Y-m-01').' 00:00:00', $timezone);
        $end = $start->modify('first day of next month');

        return new self($start, $end, Utc::of($start), Utc::of($end));
    }

    /**
     * The month before the one of $now: the last complete month.
     */
    public static function previousMonth(\DateTimeImmutable $now, \DateTimeZone $timezone): self
    {
        return self::month(self::month($now, $timezone)->start->modify('-1 day'), $timezone);
    }

    public function label(): string
    {
        return $this->start->format('Y-m');
    }
}
