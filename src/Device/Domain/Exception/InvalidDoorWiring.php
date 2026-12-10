<?php

declare(strict_types=1);

namespace App\Device\Domain\Exception;

/**
 * A locker cannot be wired to this door: the channel is already used by
 * another locker of the device (HTTP 409), or the device is installed in
 * another bay (HTTP 422).
 */
final class InvalidDoorWiring extends \DomainException
{
    public const CHANNEL_TAKEN = 'channel_taken';
    public const OTHER_BAY = 'other_bay';

    private function __construct(string $message, public readonly string $reason, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function channelTaken(string $identifier, int $channel, ?\Throwable $previous = null): self
    {
        return new self(\sprintf('Channel %d of device "%s" is already wired to another locker.', $channel, $identifier), self::CHANNEL_TAKEN, $previous);
    }

    public static function otherBay(string $identifier): self
    {
        return new self(\sprintf('Device "%s" is installed in another locker bay.', $identifier), self::OTHER_BAY);
    }
}
