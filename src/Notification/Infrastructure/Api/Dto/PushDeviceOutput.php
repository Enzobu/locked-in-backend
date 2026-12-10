<?php

namespace App\Notification\Infrastructure\Api\Dto;

use App\Notification\Domain\Entity\PushDevice;
use App\Notification\Domain\Enum\PushPlatform;

/**
 * Answer of POST /api/push-devices.
 */
final class PushDeviceOutput
{
    public function __construct(
        public readonly string $token,
        public readonly PushPlatform $platform,
        public readonly \DateTimeImmutable $registeredAt,
    ) {
    }

    public static function fromEntity(PushDevice $device): self
    {
        return new self($device->getToken(), $device->getPlatform(), $device->getLastRegisteredAt());
    }
}
