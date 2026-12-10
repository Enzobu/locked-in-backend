<?php

namespace App\Tests\Unit\Shared\Infrastructure\Serializer;

use App\Shared\Infrastructure\Serializer\UtcDateTimeNormalizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;

#[CoversClass(UtcDateTimeNormalizer::class)]
final class UtcDateTimeNormalizerTest extends TestCase
{
    private UtcDateTimeNormalizer $normalizer;

    protected function setUp(): void
    {
        $this->normalizer = new UtcDateTimeNormalizer();
    }

    public function testEveryDateIsReturnedInUtcWithItsOffset(): void
    {
        self::assertSame('2026-03-29T01:00:00+00:00', $this->normalizer->normalize(new \DateTimeImmutable('2026-03-29T03:00:00+02:00')));
        self::assertSame('2026-10-25T01:30:00+00:00', $this->normalizer->normalize(new \DateTime('2026-10-25T02:30:00', new \DateTimeZone('Europe/Paris'))));
    }

    public function testADateWithAnOffsetIsReadAsUtc(): void
    {
        $dateTime = $this->normalizer->denormalize('2026-03-29T03:00:00+02:00', \DateTimeImmutable::class);

        self::assertInstanceOf(\DateTimeImmutable::class, $dateTime);
        self::assertSame('UTC', $dateTime->getTimezone()->getName());
        self::assertSame('2026-03-29T01:00:00+00:00', $dateTime->format(\DATE_ATOM));
        self::assertInstanceOf(\DateTime::class, $this->normalizer->denormalize('2026-03-29T01:00:00Z', \DateTime::class));
        self::assertInstanceOf(\DateTimeImmutable::class, $this->normalizer->denormalize('2026-03-29T01:00:00Z', \DateTimeInterface::class));
    }

    public function testADateWithoutAnOffsetIsRefusedWithAMessageForTheClient(): void
    {
        try {
            $this->normalizer->denormalize('2026-03-29T10:00:00', \DateTimeImmutable::class, null, ['deserialization_path' => 'startsAt']);
            self::fail('A date without an offset must be refused.');
        } catch (NotNormalizableValueException $e) {
            self::assertTrue($e->canUseMessageForUser());
            self::assertSame('startsAt', $e->getPath());
            self::assertStringStartsWith('startsAt must be an ISO 8601 date and time with an offset', $e->getMessage());
        }
    }

    public function testANonStringIsRefused(): void
    {
        $this->expectException(NotNormalizableValueException::class);

        $this->normalizer->denormalize(1774771200, \DateTimeImmutable::class);
    }

    public function testACalendarDateKeepsItsOwnFormat(): void
    {
        $context = [DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'];

        $date = $this->normalizer->denormalize('1990-05-01', \DateTimeImmutable::class, null, $context);
        self::assertSame('1990-05-01T00:00:00+00:00', $date->format(\DATE_ATOM));
        self::assertSame('1990-05-01', $this->normalizer->normalize($date, null, $context));

        $this->expectException(NotNormalizableValueException::class);
        $this->normalizer->denormalize('1990-05-01T00:00:00+02:00', \DateTimeImmutable::class, null, $context);
    }
}
