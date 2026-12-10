<?php

declare(strict_types=1);

namespace App\Device\Application\RegisterLockerDevice;

final readonly class RegisterLockerDeviceCommand
{
    public function __construct(
        // What the board sends as "deviceId" in its identify message.
        public string $identifier,
        public int $lockerBayId,
    ) {
    }
}
