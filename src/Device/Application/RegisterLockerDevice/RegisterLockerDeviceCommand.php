<?php

declare(strict_types=1);

namespace App\Device\Application\RegisterLockerDevice;

use App\Device\Domain\Entity\LockerDevice;

final readonly class RegisterLockerDeviceCommand
{
    public function __construct(
        // What the board sends as "deviceId" in its identify message.
        public string $identifier,
        public int $lockerBayId,
        // Number of doors of the board (#89).
        public int $channelCount = LockerDevice::DEFAULT_CHANNEL_COUNT,
    ) {
    }
}
