<?php

namespace App\Notification\Application\RegisterPushDevice;

use App\Identity\Domain\Entity\Customer;
use App\Notification\Domain\Enum\PushPlatform;

final class RegisterPushDeviceCommand
{
    public function __construct(
        public readonly Customer $customer,
        public readonly string $token,
        public readonly PushPlatform $platform,
    ) {
    }
}
