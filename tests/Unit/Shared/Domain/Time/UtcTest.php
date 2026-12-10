<?php

namespace App\Tests\Unit\Shared\Domain\Time;

use App\Shared\Domain\Time\InvalidDateTime;
use App\Shared\Domain\Time\Utc;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Utc::class)]
#[CoversClass(InvalidDateTime::class)]
final class UtcTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function datesWithAnOffset(): iterable
    {
        yield 'Z' => ['2026-07-01T10:00:00Z', '2026-07-01T10:00:00+00:00'];
        yield 'summer time in Paris' => ['2026-07-01T10:00:00+02:00', '2026-07-01T08:00:00+00:00'];
        yield 'winter time in Paris' => ['2026-12-24T10:00:00+01:00', '2026-12-24T09:00:00+00:00'];
        yield 'negative offset' => ['2026-12-24T10:00:00-05:00', '2026-12-24T15:00:00+00:00'];
        yield 'offset without colon' => ['2026-12-24T10:00:00+0100', '2026-12-24T09:00:00+00:00'];
        yield 'no seconds' => ['2026-12-24T10:00+01:00', '2026-12-24T09:00:00+00:00'];
        yield 'fraction of a second' => ['2026-12-24T10:00:00.250+01:00', '2026-12-24T09:00:00+00:00'];
        yield 'last hour before the spring change' => ['2026-03-29T01:59:00+01:00', '2026-03-29T00:59:00+00:00'];
        yield 'first hour after the spring change' => ['2026-03-29T03:00:00+02:00', '2026-03-29T01:00:00+00:00'];
        yield '02:30 before the autumn change' => ['2026-10-25T02:30:00+02:00', '2026-10-25T00:30:00+00:00'];
        yield '02:30 after the autumn change' => ['2026-10-25T02:30:00+01:00', '2026-10-25T01:30:00+00:00'];
        yield 'year change' => ['2027-01-01T00:30:00+01:00', '2026-12-31T23:30:00+00:00'];
    }

    #[DataProvider('datesWithAnOffset')]
    public function testADateWithAnOffsetBecomesTheSameInstantInUtc(string $value, string $expected): void
    {
        $dateTime = Utc::parse($value);

        self::assertSame('UTC', $dateTime->getTimezone()->getName());
        self::assertSame($expected, $dateTime->format(Utc::FORMAT));
        self::assertSame($expected, Utc::format($dateTime));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedValues(): iterable
    {
        yield 'no offset' => ['2026-03-29T10:00:00'];
        yield 'no offset, no seconds' => ['2026-03-29T10:00'];
        yield 'space instead of T' => ['2026-03-29 10:00:00+02:00'];
        yield 'date only' => ['2026-03-29'];
        yield 'relative format' => ['tomorrow'];
        yield 'time zone name' => ['2026-03-29T10:00:00 Europe/Paris'];
        yield 'timestamp' => ['1774771200'];
        yield 'empty' => [''];
        yield 'impossible day' => ['2026-02-30T10:00:00Z'];
        yield 'impossible hour' => ['2026-03-29T24:00:00Z'];
        yield 'impossible minute' => ['2026-03-29T10:60:00Z'];
        yield 'impossible second' => ['2026-03-29T10:00:60Z'];
    }

    #[DataProvider('refusedValues')]
    public function testADateWithoutAnOffsetOrInvalidIsRefused(string $value): void
    {
        $this->expectException(InvalidDateTime::class);

        Utc::parse($value);
    }

    public function testTheMessageExplainsHowToSendTheOffset(): void
    {
        try {
            Utc::parse('2026-03-29T10:00:00');
            self::fail('A date without an offset must be refused.');
        } catch (InvalidDateTime $e) {
            self::assertStringContainsString('must be an ISO 8601 date and time with an offset (Z or ±hh:mm), e.g. 2026-12-24T10:00:00+01:00; "2026-03-29T10:00:00" given.', $e->getMessage());
        }
    }

    public function testTheResultDoesNotDependOnTheTimeZoneOfPhp(): void
    {
        $default = date_default_timezone_get();
        date_default_timezone_set('Pacific/Kiritimati');
        try {
            self::assertSame('2026-03-29T01:00:00+00:00', Utc::format(Utc::parse('2026-03-29T03:00:00+02:00')));
            self::assertSame('2026-03-29T01:00:00+00:00', Utc::format(new \DateTimeImmutable('2026-03-29T03:00:00', new \DateTimeZone('Europe/Paris'))));
        } finally {
            date_default_timezone_set($default);
        }
    }

    public function testOfKeepsTheInstant(): void
    {
        $paris = new \DateTime('2026-10-25T02:30:00+01:00');
        $utc = Utc::of($paris);

        self::assertSame($paris->getTimestamp(), $utc->getTimestamp());
        self::assertSame('UTC', $utc->getTimezone()->getName());
    }
}
