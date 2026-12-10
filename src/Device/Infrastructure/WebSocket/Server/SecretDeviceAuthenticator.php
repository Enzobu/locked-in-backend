<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

use App\Device\Application\AuthenticateDevice\AuthenticateDevice;
use App\Device\Application\AuthenticateDevice\AuthenticateDeviceCommand;

/**
 * Authenticates a board by its secret (#71): {"deviceId": …, "secret": …} in
 * the identify message, checked against the stored hash. A database error
 * rejects the board, which reconnects later.
 */
final class SecretDeviceAuthenticator implements DeviceAuthenticator
{
    public function __construct(
        private readonly AuthenticateDevice $authenticateDevice,
        private readonly DatabaseGuard $database,
    ) {
    }

    public function authenticate(array $identify, DeviceConnection $connection): ?string
    {
        $device = $this->database->run(
            'authenticate a device',
            fn () => ($this->authenticateDevice)(new AuthenticateDeviceCommand($identify['deviceId'] ?? null, $identify['secret'] ?? null)),
        );

        return $device?->getIdentifier();
    }
}
