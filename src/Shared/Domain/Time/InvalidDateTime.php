<?php

namespace App\Shared\Domain\Time;

/**
 * A date and time without an offset, or not a valid date (#85). The message
 * starts with "must": the caller puts the name of the field before it.
 */
final class InvalidDateTime extends \InvalidArgumentException
{
    public static function withoutOffset(string $value): self
    {
        return new self(sprintf('must be an ISO 8601 date and time with an offset (Z or ±hh:mm), e.g. %s; "%s" given.', Utc::EXAMPLE, self::excerpt($value)));
    }

    public static function invalid(string $value, ?\Throwable $previous = null): self
    {
        return new self(sprintf('must be a valid date and time; "%s" given.', self::excerpt($value)), 0, $previous);
    }

    private static function excerpt(string $value): string
    {
        return mb_strlen($value) > 40 ? mb_substr($value, 0, 40).'…' : $value;
    }
}
