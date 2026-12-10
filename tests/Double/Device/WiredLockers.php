<?php

declare(strict_types=1);

namespace App\Tests\Double\Device;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Device\Domain\Entity\LockerDevice;

/**
 * Lockers wired to a door of a device, for unit tests (no database).
 */
final class WiredLockers
{
    /**
     * A device with the secret "<identifier>-fixture-secret" (#71).
     */
    public static function device(string $identifier = 'device-a', ?LockerBay $lockerBay = null): LockerDevice
    {
        $device = new LockerDevice($identifier, $lockerBay ?? (new LockerBay())->setName('Bay'));
        $device->issueCredentials(self::secret($identifier), new \DateTimeImmutable('2026-12-01'));

        return $device;
    }

    public static function secret(string $identifier): string
    {
        return $identifier.'-fixture-secret';
    }

    public static function on(LockerDevice|string $device = 'device-a', int $channel = 1): Locker
    {
        $device = \is_string($device) ? self::device($device) : $device;

        return (new Locker())
            ->setLockerBay($device->getLockerBay())
            ->wireTo($device, $channel);
    }
}
