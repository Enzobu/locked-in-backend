<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Device\Application\DevicePresence;
use App\Device\Domain\Entity\LockerDevice;

/**
 * Boards of a bay in the admin API (#89): how many are installed, how many
 * are online, and the last message received from any of them. Each board
 * is detailed by /admin/locker-devices?lockerBayId=.
 */
final class BayDevicesOutput
{
    public function __construct(
        public readonly int $total = 0,
        public readonly int $online = 0,
        public readonly ?\DateTimeImmutable $lastSeenAt = null,
    ) {
    }

    /**
     * @param list<LockerDevice> $devices
     */
    public static function fromDevices(array $devices, DevicePresence $presence): self
    {
        $online = 0;
        $lastSeenAt = null;
        foreach ($devices as $device) {
            if ($presence->isOnline($device)) {
                ++$online;
            }
            $seen = $device->getLastSeenAt();
            if ($seen !== null && ($lastSeenAt === null || $seen > $lastSeenAt)) {
                $lastSeenAt = $seen;
            }
        }

        return new self(\count($devices), $online, $lastSeenAt);
    }
}
