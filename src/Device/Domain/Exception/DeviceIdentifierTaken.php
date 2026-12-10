<?php

declare(strict_types=1);

namespace App\Device\Domain\Exception;

/**
 * Another device already uses this identifier. Translated to HTTP 409.
 */
final class DeviceIdentifierTaken extends \DomainException
{
    public static function of(string $identifier, ?\Throwable $previous = null): self
    {
        return new self(\sprintf('A device with the identifier "%s" already exists.', $identifier), 0, $previous);
    }
}
