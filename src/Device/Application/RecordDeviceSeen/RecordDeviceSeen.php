<?php

declare(strict_types=1);

namespace App\Device\Application\RecordDeviceSeen;

use App\Device\Domain\Repository\DeviceLockerRepositoryInterface;
use App\Device\Domain\Repository\LockerDeviceRepositoryInterface;

/**
 * A device showed up (identify, heartbeat, command result): the device and
 * the lockers wired to it are reachable, so their lastSeenAt moves forward.
 */
final class RecordDeviceSeen
{
    public function __construct(
        private readonly LockerDeviceRepositoryInterface $devices,
        private readonly DeviceLockerRepositoryInterface $deviceLockers,
    ) {
    }

    /**
     * Returns the number of lockers updated (0 for an unknown device).
     */
    public function __invoke(RecordDeviceSeenCommand $command): int
    {
        $device = $this->devices->findOneByIdentifier($command->deviceId);
        if ($device === null) {
            return 0;
        }

        $device->markSeen($command->seenAt);
        $this->devices->save($device);

        return $this->deviceLockers->markLockersSeen($device, $command->seenAt);
    }
}
