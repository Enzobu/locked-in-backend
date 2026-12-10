<?php

namespace App\Catalog\Infrastructure\Api;

use App\Catalog\Domain\Exception\InvalidAvailabilityWindow;
use App\Catalog\Infrastructure\Doctrine\Search\GeoCircle;
use App\Shared\Infrastructure\Api\PaginatedCollection;

/**
 * Query filters of the locker bay search (#94), read from $context['filters'].
 * As everywhere in the API, an invalid search filter is ignored. The time
 * window is the exception: a malformed or half-given window is refused (422)
 * rather than silently replaced by "now".
 */
final class LockerBaySearchFilters
{
    public const TEXT = 'q';
    public const CITY = 'city';
    public const LATITUDE = 'latitude';
    public const LONGITUDE = 'longitude';
    public const RADIUS = 'radius';
    public const SPECIFICATION = 'specificationId';
    public const RECHARGEABLE = 'rechargeable';
    public const AVAILABLE = 'available';
    public const STARTS_AT = 'startsAt';
    public const ENDS_AT = 'endsAt';

    public const DEFAULT_RADIUS_KM = 10.0;
    public const MAX_RADIUS_KM = 100.0;

    /**
     * ISO 8601 date and time with an explicit offset. A "+" left unencoded in
     * the query string arrives as a space and is put back.
     */
    private const DATE_TIME_PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:?\d{2})$/';

    /**
     * The requested window, null when neither bound is given.
     *
     * @param array<string, mixed> $context
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}|null
     *
     * @throws InvalidAvailabilityWindow when only one bound is given, or a bound is not an ISO 8601 date and time
     */
    public static function window(array $context, bool $required = false): ?array
    {
        $startsAt = $context['filters'][self::STARTS_AT] ?? null;
        $endsAt = $context['filters'][self::ENDS_AT] ?? null;

        if ($startsAt === null && $endsAt === null && !$required) {
            return null;
        }
        if ($startsAt === null || $endsAt === null) {
            throw InvalidAvailabilityWindow::because('Both startsAt and endsAt are required.');
        }

        return [self::dateTime(self::STARTS_AT, $startsAt), self::dateTime(self::ENDS_AT, $endsAt)];
    }

    /**
     * Search area, null unless latitude and longitude are both valid. The
     * radius (km) defaults to 10 and is capped at 100.
     *
     * @param array<string, mixed> $context
     */
    public static function near(array $context): ?GeoCircle
    {
        $latitude = self::number($context, self::LATITUDE);
        $longitude = self::number($context, self::LONGITUDE);
        if ($latitude === null || $longitude === null || abs($latitude) > 90 || abs($longitude) > 180) {
            return null;
        }

        $radius = self::number($context, self::RADIUS);
        $radius = $radius !== null && $radius > 0 ? min($radius, self::MAX_RADIUS_KM) : self::DEFAULT_RADIUS_KM;

        return new GeoCircle($latitude, $longitude, $radius);
    }

    /**
     * true for "true"/"1", false for "false"/"0", null (no filter) otherwise.
     *
     * @param array<string, mixed> $context
     */
    public static function rechargeable(array $context): ?bool
    {
        $value = $context['filters'][self::RECHARGEABLE] ?? null;
        if (!\is_string($value)) {
            return null;
        }

        return match (strtolower($value)) {
            'true', '1' => true,
            'false', '0' => false,
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function specificationId(array $context): ?int
    {
        return PaginatedCollection::intFilter($context, self::SPECIFICATION);
    }

    /** OpenAPI descriptions, shared by the bay search and the availability of a bay. */
    public const STARTS_AT_DESCRIPTION = 'Start of the time window, ISO 8601 with an offset (2026-12-24T10:00:00+01:00, "+" encoded as %2B). Same rules as a booking: at most 5 minutes in the past, at most 90 days ahead.';
    public const ENDS_AT_DESCRIPTION = 'End of the time window, after startsAt. A locker whose bay does not accept this duration is not available.';
    public const SPECIFICATION_DESCRIPTION = 'Only the lockers of this size (specification id).';
    public const RECHARGEABLE_DESCRIPTION = 'true: only the rechargeable lockers; false: only the others.';

    private static function dateTime(string $name, mixed $value): \DateTimeImmutable
    {
        $value = \is_string($value) ? str_replace(' ', '+', trim($value)) : null;
        if ($value === null || preg_match(self::DATE_TIME_PATTERN, $value) !== 1) {
            throw InvalidAvailabilityWindow::because(sprintf('%s must be an ISO 8601 date and time with an offset, e.g. 2026-12-24T10:00:00+01:00.', $name));
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception $e) {
            throw InvalidAvailabilityWindow::because(sprintf('%s is not a valid date and time.', $name), $e);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private static function number(array $context, string $name): ?float
    {
        $value = $context['filters'][$name] ?? null;

        return \is_string($value) && is_numeric($value) ? (float) $value : null;
    }
}
