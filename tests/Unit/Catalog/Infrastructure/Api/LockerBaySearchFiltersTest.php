<?php

namespace App\Tests\Unit\Catalog\Infrastructure\Api;

use App\Catalog\Domain\Exception\InvalidAvailabilityWindow;
use App\Catalog\Infrastructure\Api\LockerBaySearchFilters;
use App\Catalog\Infrastructure\Doctrine\Search\GeoCircle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LockerBaySearchFilters::class)]
#[CoversClass(GeoCircle::class)]
final class LockerBaySearchFiltersTest extends TestCase
{
    /**
     * @param array<string, string> $filters
     *
     * @return array<string, mixed>
     */
    private static function context(array $filters): array
    {
        return ['filters' => $filters];
    }

    public function testNoWindowUnlessRequired(): void
    {
        self::assertNull(LockerBaySearchFilters::window(self::context([])));

        $this->expectException(InvalidAvailabilityWindow::class);
        LockerBaySearchFilters::window(self::context([]), required: true);
    }

    public function testWindowIsParsedWithItsOffset(): void
    {
        [$start, $end] = LockerBaySearchFilters::window(self::context([
            'startsAt' => '2026-12-24T10:00:00+01:00',
            // An unencoded "+" arrives as a space.
            'endsAt' => '2026-12-24T12:30:00 01:00',
        ]));

        self::assertSame('2026-12-24T09:00:00+00:00', $start->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM));
        self::assertSame('2026-12-24T11:30:00+00:00', $end->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM));

        [$start] = LockerBaySearchFilters::window(self::context(['startsAt' => '2026-12-24T10:00Z', 'endsAt' => '2026-12-24T11:00:00.5Z']));
        self::assertSame('2026-12-24T10:00:00+00:00', $start->format(DATE_ATOM));
    }

    public function testMalformedOrHalfWindowIsRefused(): void
    {
        $cases = [
            'start only' => ['startsAt' => '2026-12-24T10:00:00Z'],
            'end only' => ['endsAt' => '2026-12-24T10:00:00Z'],
            'no offset' => ['startsAt' => '2026-12-24T10:00:00', 'endsAt' => '2026-12-24T12:00:00Z'],
            'relative' => ['startsAt' => 'tomorrow', 'endsAt' => '2026-12-24T12:00:00Z'],
            'date only' => ['startsAt' => '2026-12-24', 'endsAt' => '2026-12-25'],
            'impossible date' => ['startsAt' => '2026-13-45T10:00:00Z', 'endsAt' => '2026-12-24T12:00:00Z'],
        ];

        foreach ($cases as $case => $filters) {
            try {
                LockerBaySearchFilters::window(self::context($filters));
                self::fail($case.' accepted');
            } catch (InvalidAvailabilityWindow) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testNearNeedsBothCoordinatesAndCapsTheRadius(): void
    {
        self::assertNull(LockerBaySearchFilters::near(self::context(['latitude' => '48.85'])));
        self::assertNull(LockerBaySearchFilters::near(self::context(['latitude' => 'abc', 'longitude' => '2.35'])));
        self::assertNull(LockerBaySearchFilters::near(self::context(['latitude' => '91', 'longitude' => '2.35'])));

        $near = LockerBaySearchFilters::near(self::context(['latitude' => '48.85', 'longitude' => '2.35']));
        self::assertEquals(new GeoCircle(48.85, 2.35, 10.0), $near);

        self::assertSame(2.5, LockerBaySearchFilters::near(self::context(['latitude' => '48.85', 'longitude' => '2.35', 'radius' => '2.5']))?->radiusKm);
        self::assertSame(100.0, LockerBaySearchFilters::near(self::context(['latitude' => '48.85', 'longitude' => '2.35', 'radius' => '5000']))?->radiusKm);
        self::assertSame(10.0, LockerBaySearchFilters::near(self::context(['latitude' => '48.85', 'longitude' => '2.35', 'radius' => '-1']))?->radiusKm);
    }

    public function testRechargeableIsATriState(): void
    {
        self::assertTrue(LockerBaySearchFilters::rechargeable(self::context(['rechargeable' => 'true'])));
        self::assertTrue(LockerBaySearchFilters::rechargeable(self::context(['rechargeable' => '1'])));
        self::assertFalse(LockerBaySearchFilters::rechargeable(self::context(['rechargeable' => 'FALSE'])));
        self::assertFalse(LockerBaySearchFilters::rechargeable(self::context(['rechargeable' => '0'])));
        self::assertNull(LockerBaySearchFilters::rechargeable(self::context(['rechargeable' => 'maybe'])));
        self::assertNull(LockerBaySearchFilters::rechargeable(self::context([])));
    }

    public function testBoundingBoxContainsTheCircle(): void
    {
        $box = (new GeoCircle(48.0, 2.0, 111.19))->boundingBox();

        // 111.19 km is one degree of latitude.
        self::assertEqualsWithDelta(47.0, $box['minLat'], 0.001);
        self::assertEqualsWithDelta(49.0, $box['maxLat'], 0.001);
        // Wider in longitude away from the equator: 1 / cos(48°).
        self::assertEqualsWithDelta(2.0 - 1.4945, $box['minLng'], 0.001);
        self::assertEqualsWithDelta(2.0 + 1.4945, $box['maxLng'], 0.001);

        $pole = (new GeoCircle(89.99, 0.0, 50))->boundingBox();
        self::assertSame(90.0, $pole['maxLat']);
        self::assertSame(-180.0, $pole['minLng']);
        self::assertSame(180.0, $pole['maxLng']);
    }
}
