<?php

declare(strict_types=1);

namespace App\Device\Application\RecordDeviceSeen;

use App\Device\Domain\Repository\DeviceLockerRepositoryInterface;

/**
 * A device showed up (identify, heartbeat, command result): the lockers it
 * drives are reachable, so their lastSeenAt moves forward.
 */
final class RecordDeviceSeen
{
    public function __construct(
        private readonly DeviceLockerRepositoryInterface $deviceLockers,
    ) {
    }

    /**
     * Returns the number of lockers updated.
     */
    public function __invoke(RecordDeviceSeenCommand $command): int
    {
        return $this->deviceLockers->markLockersSeen($command->deviceId, $command->seenAt);
    }
}
