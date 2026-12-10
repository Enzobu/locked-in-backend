<?php

declare(strict_types=1);

namespace App\Device\Application\RecordDeviceSeen;

use App\Booking\Application\LockerStateService;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Device\Application\RecordLockerEvent\RecordLockerEventCommand;
use App\Device\Domain\Entity\LockerEvent;
use App\Device\Domain\Repository\DeviceLockerRepositoryInterface;
use App\Device\Domain\Repository\LockerDeviceRepositoryInterface;
use App\Device\Domain\Repository\LockerEventRepositoryInterface;

/**
 * A device showed up (identify, heartbeat, command result): the device and
 * the lockers wired to it are reachable, so their lastSeenAt moves forward.
 * Lockers marked OFFLINE by DetectOfflineDevices get back the status their
 * reservations give them (#72).
 */
final class RecordDeviceSeen
{
    public function __construct(
        private readonly LockerDeviceRepositoryInterface $devices,
        private readonly DeviceLockerRepositoryInterface $deviceLockers,
        private readonly LockerEventRepositoryInterface $events,
        private readonly LockerStateService $lockerState,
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

        $offline = $this->deviceLockers->findLockersOf($device, LockerStatus::OFFLINE);
        foreach ($offline as $locker) {
            // OFFLINE is sticky for LockerStateService: clear it, then derive.
            $locker->setStatus(LockerStatus::AVAILABLE);
            $this->lockerState->recompute($locker, $command->seenAt);
            $this->events->save((new LockerEvent())
                ->setLocker($locker)
                ->setType(RecordLockerEventCommand::DEVICE_ONLINE)
                ->setPayload(['deviceId' => $command->deviceId, 'status' => $locker->getStatus()->value])
                ->setOccurredAt($command->seenAt));
        }

        return $this->deviceLockers->markLockersSeen($device, $command->seenAt);
    }
}
