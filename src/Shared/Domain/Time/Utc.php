<?php

namespace App\Shared\Domain\Time;

/**
 * Dates that do not depend on the time zone of the server (#85).
 *
 * Every instant is stored, computed and returned in UTC. The API only accepts
 * ISO 8601 dates and times that carry their offset (Z or ±hh:mm): a date
 * without an offset would be read in the time zone of the server, and a
 * booking made at 10:00 in Paris could start at 10:00 UTC. The local time of
 * the lockers (APP_TIMEZONE) is only used to display a date to a person
 * (emails, push notifications, invoices) and to cut calendar periods (invoice
 * series, monthly payouts, revenue).
 */
final class Utc
{
    /** ISO 8601 / RFC 3339 date and time with a mandatory offset, seconds and fractions optional. */
    public const ISO_8601_PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d{1,6})?)?(?:Z|[+-]\d{2}:?\d{2})$/';

    /** Format of every date and time returned by the API: 2026-03-29T01:00:00+00:00. */
    public const FORMAT = 'Y-m-d\TH:i:sP';

    public const EXAMPLE = '2026-12-24T10:00:00+01:00';

    private function __construct()
    {
    }

    public static function zone(): \DateTimeZone
    {
        static $utc = null;

        return $utc ??= new \DateTimeZone('UTC');
    }

    /**
     * The same instant, expressed in UTC (the date itself when it already is).
     */
    public static function of(\DateTimeInterface $dateTime): \DateTimeImmutable
    {
        if ($dateTime instanceof \DateTimeImmutable && $dateTime->getTimezone()->getName() === 'UTC') {
            return $dateTime;
        }

        return \DateTimeImmutable::createFromInterface($dateTime)->setTimezone(self::zone());
    }

    /**
     * Parses an ISO 8601 date and time with an offset into a UTC instant.
     *
     * @throws InvalidDateTime when the value has no offset or is not a valid date
     */
    public static function parse(string $value): \DateTimeImmutable
    {
        $value = trim($value);
        if (preg_match(self::ISO_8601_PATTERN, $value) !== 1) {
            throw InvalidDateTime::withoutOffset($value);
        }

        try {
            $dateTime = new \DateTimeImmutable($value);
        } catch (\Exception $e) {
            throw InvalidDateTime::invalid($value, $e);
        }

        // PHP rolls an impossible date or time over (2026-02-30 -> 2026-03-02): refused.
        $seconds = ($value[16] ?? '') === ':' ? substr($value, 17, 2) : '00';
        if ($dateTime->format('Y-m-d\TH:i') !== substr($value, 0, 16) || $dateTime->format('s') !== $seconds) {
            throw InvalidDateTime::invalid($value);
        }

        return $dateTime->setTimezone(self::zone());
    }

    public static function format(\DateTimeInterface $dateTime): string
    {
        return self::of($dateTime)->format(self::FORMAT);
    }
}
