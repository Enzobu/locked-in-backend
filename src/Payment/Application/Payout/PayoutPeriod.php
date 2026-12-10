<?php

namespace App\Payment\Application\Payout;

/**
 * A calendar month in the display time zone (#98), and its bounds as
 * instants in the time zone the database stores (PHP's default, UTC).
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
        $storage = new \DateTimeZone(date_default_timezone_get());

        return new self($start, $end, $start->setTimezone($storage), $end->setTimezone($storage));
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
