<?php

namespace App\Shared\Infrastructure\Doctrine\Type;

use App\Shared\Domain\Time\Utc;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Types\DateTimeImmutableType;

/**
 * Replaces the "datetime_immutable" type of Doctrine (doctrine.yaml, #85): the
 * DATETIME columns hold UTC, whatever the time zone of PHP or of the date.
 *
 * A date is converted to UTC before it is written (a date in +02:00 is not
 * stored with its local hour), and a column is read as UTC (not in the
 * default time zone of PHP). Same column type and name: no schema change.
 */
final class UtcDateTimeImmutableType extends DateTimeImmutableType
{
    public function convertToDatabaseValue($value, AbstractPlatform $platform): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return Utc::of($value)->format($platform->getDateTimeFormatString());
        }

        return parent::convertToDatabaseValue($value, $platform);
    }

    public function convertToPHPValue($value, AbstractPlatform $platform): ?\DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return Utc::of($value);
        }

        if (!\is_string($value)) {
            throw ConversionException::conversionFailed($value, $this->getName());
        }

        $dateTime = \DateTimeImmutable::createFromFormat('!'.$platform->getDateTimeFormatString(), $value, Utc::zone())
            ?: \DateTimeImmutable::createFromFormat('!'.$platform->getDateTimeFormatString().'.u', $value, Utc::zone());
        if ($dateTime === false) {
            throw ConversionException::conversionFailedFormat($value, $this->getName(), $platform->getDateTimeFormatString());
        }

        return $dateTime;
    }
}
