<?php

declare(strict_types=1);

namespace App\Device\Application\AuthenticateDevice;

use App\Device\Domain\Entity\LockerDevice;
use App\Device\Domain\Repository\LockerDeviceRepositoryInterface;

/**
 * Checks the identify message of a board (#71): a registered device, with
 * credentials, and the right secret. Called by the WebSocket server.
 */
final class AuthenticateDevice
{
    public function __construct(
        private readonly LockerDeviceRepositoryInterface $devices,
    ) {
    }

    /**
     * Returns null when the board must be rejected, whatever the reason: the
     * board learns nothing about which part was wrong.
     */
    public function __invoke(AuthenticateDeviceCommand $command): ?LockerDevice
    {
        $identifier = $command->identifier;
        if (!\is_string($identifier) || preg_match(LockerDevice::IDENTIFIER_PATTERN, $identifier) !== 1) {
            return null;
        }

        $device = $this->devices->findOneByIdentifier($identifier);

        return $device !== null && $device->verifySecret($command->secret) ? $device : null;
    }
}
