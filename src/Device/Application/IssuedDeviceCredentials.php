<?php

declare(strict_types=1);

namespace App\Device\Application;

use App\Device\Domain\Entity\LockerDevice;

/**
 * A device with the secret just issued to it. The secret is not stored in
 * clear: this is the only time it can be read (#71).
 */
final readonly class IssuedDeviceCredentials
{
    public function __construct(
        public LockerDevice $device,
        #[\SensitiveParameter]
        public string $secret,
    ) {
    }
}
