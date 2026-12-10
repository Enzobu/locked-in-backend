<?php

declare(strict_types=1);

namespace App\Device\Domain\Exception;

/**
 * A device or a locker bay referenced by a request does not exist (or is out
 * of the caller's scope). Translated to HTTP 422.
 */
final class UnknownDeviceReference extends \DomainException
{
    public static function of(string $what, int|string $id): self
    {
        return new self(\sprintf('%s "%s" does not exist.', $what, $id));
    }
}
