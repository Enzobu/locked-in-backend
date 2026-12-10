<?php

declare(strict_types=1);

namespace App\Device\Application\AuthenticateDevice;

final readonly class AuthenticateDeviceCommand
{
    public function __construct(
        // "deviceId" of the identify message.
        public mixed $identifier,
        #[\SensitiveParameter]
        public mixed $secret,
    ) {
    }
}
