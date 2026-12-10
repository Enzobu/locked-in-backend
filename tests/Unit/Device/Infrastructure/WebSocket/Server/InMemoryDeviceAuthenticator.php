<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Infrastructure\WebSocket\Server;

use App\Device\Application\AuthenticateDevice\AuthenticateDevice;
use App\Device\Application\AuthenticateDevice\AuthenticateDeviceCommand;
use App\Device\Infrastructure\WebSocket\Server\DeviceAuthenticator;
use App\Device\Infrastructure\WebSocket\Server\DeviceConnection;
use App\Tests\Double\Device\InMemoryLockerDeviceRepository;

/**
 * The AuthenticateDevice use case over an in-memory device repository, as
 * SecretDeviceAuthenticator runs it over Doctrine.
 */
final class InMemoryDeviceAuthenticator implements DeviceAuthenticator
{
    public function __construct(
        public readonly InMemoryLockerDeviceRepository $devices = new InMemoryLockerDeviceRepository(),
    ) {
    }

    public function authenticate(array $identify, DeviceConnection $connection): ?string
    {
        return (new AuthenticateDevice($this->devices))(new AuthenticateDeviceCommand($identify['deviceId'] ?? null, $identify['secret'] ?? null))
            ?->getIdentifier();
    }
}
