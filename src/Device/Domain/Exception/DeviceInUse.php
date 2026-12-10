<?php

declare(strict_types=1);

namespace App\Device\Domain\Exception;

/**
 * A change of a board would break the wiring of its lockers (#89): deleting
 * it or moving it to another bay while lockers are wired to it, or removing
 * a channel a locker is wired to. Translated to HTTP 409.
 */
final class DeviceInUse extends \DomainException
{
    public static function wired(string $identifier, int $lockers): self
    {
        return new self(\sprintf('%d locker(s) are wired to device "%s": unwire them first.', $lockers, $identifier));
    }

    public static function channelWired(string $identifier, int $channel): self
    {
        return new self(\sprintf('Channel %d of device "%s" is wired to a locker: unwire it first.', $channel, $identifier));
    }
}
