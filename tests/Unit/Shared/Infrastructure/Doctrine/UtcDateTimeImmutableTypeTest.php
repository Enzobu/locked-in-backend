<?php

namespace App\Tests\Unit\Shared\Infrastructure\Doctrine;

use App\Shared\Infrastructure\Doctrine\Type\UtcDateTimeImmutableType;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Types\ConversionException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(UtcDateTimeImmutableType::class)]
final class UtcDateTimeImmutableTypeTest extends TestCase
{
    private UtcDateTimeImmutableType $type;
    private MariaDBPlatform $platform;
    private string $defaultTimezone;

    protected function setUp(): void
    {
        $this->type = new UtcDateTimeImmutableType();
        $this->platform = new MariaDBPlatform();
        // A PHP that is not in UTC must not change what is stored or read.
        $this->defaultTimezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Paris');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->defaultTimezone);
    }

    public function testADateIsStoredInUtc(): void
    {
        self::assertSame('2026-03-29 01:00:00', $this->type->convertToDatabaseValue(new \DateTimeImmutable('2026-03-29T03:00:00+02:00'), $this->platform));
        self::assertSame('2026-10-25 00:30:00', $this->type->convertToDatabaseValue(new \DateTimeImmutable('2026-10-25T02:30:00+02:00'), $this->platform));
        self::assertSame('2026-10-25 01:30:00', $this->type->convertToDatabaseValue(new \DateTimeImmutable('2026-10-25T02:30:00+01:00'), $this->platform));
        // Default time zone of PHP (Paris here): converted too.
        self::assertSame('2026-07-01 08:00:00', $this->type->convertToDatabaseValue(new \DateTimeImmutable('2026-07-01 10:00:00'), $this->platform));
        self::assertNull($this->type->convertToDatabaseValue(null, $this->platform));
    }

    public function testAColumnIsReadAsUtc(): void
    {
        $dateTime = $this->type->convertToPHPValue('2026-03-29 01:00:00', $this->platform);

        self::assertInstanceOf(\DateTimeImmutable::class, $dateTime);
        self::assertSame('UTC', $dateTime->getTimezone()->getName());
        self::assertSame('2026-03-29T01:00:00+00:00', $dateTime->format(\DATE_ATOM));
        self::assertSame('2026-03-29T01:00:00+00:00', $this->type->convertToPHPValue('2026-03-29 01:00:00.000000', $this->platform)?->format(\DATE_ATOM));
        self::assertNull($this->type->convertToPHPValue(null, $this->platform));
    }

    public function testTheTwoHalfPastTwoOfTheAutumnChangeStayDistinct(): void
    {
        $first = new \DateTimeImmutable('2026-10-25T02:30:00+02:00');
        $second = new \DateTimeImmutable('2026-10-25T02:30:00+01:00');

        $readFirst = $this->type->convertToPHPValue($this->type->convertToDatabaseValue($first, $this->platform), $this->platform);
        $readSecond = $this->type->convertToPHPValue($this->type->convertToDatabaseValue($second, $this->platform), $this->platform);

        self::assertSame($first->getTimestamp(), $readFirst?->getTimestamp());
        self::assertSame($second->getTimestamp(), $readSecond?->getTimestamp());
        self::assertSame(3600, ($readSecond?->getTimestamp() ?? 0) - ($readFirst?->getTimestamp() ?? 0));
    }

    public function testAnInvalidValueIsRefused(): void
    {
        $this->expectException(ConversionException::class);

        $this->type->convertToPHPValue('not a date', $this->platform);
    }
}
