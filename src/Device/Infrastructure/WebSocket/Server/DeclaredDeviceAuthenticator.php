<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

/**
 * Trusts the device id the board declares, as long as it is well formed.
 * NOT an authentication: anyone reaching the port can claim any device id.
 * To be replaced by a secret per device (#71).
 */
final class DeclaredDeviceAuthenticator implements DeviceAuthenticator
{
    // Same length as Locker::$deviceId.
    private const DEVICE_ID_PATTERN = '/^[A-Za-z0-9._:-]{1,100}$/';

    public function authenticate(array $identify, DeviceConnection $connection): ?string
    {
        $deviceId = $identify['deviceId'] ?? null;

        return \is_string($deviceId) && preg_match(self::DEVICE_ID_PATTERN, $deviceId) === 1 ? $deviceId : null;
    }
}
