<?php

declare(strict_types=1);

namespace App\Device\Application\DetectOfflineDevices;

use App\Catalog\Domain\Enum\LockerStatus;
use App\Device\Application\RecordLockerEvent\RecordLockerEventCommand;
use App\Device\Domain\Entity\LockerEvent;
use App\Device\Domain\Repository\DeviceLockerRepositoryInterface;
use App\Device\Domain\Repository\LockerDeviceRepositoryInterface;
use App\Device\Domain\Repository\LockerEventRepositoryInterface;

/**
 * A board that sent nothing for a while is offline (#72): the lockers wired
 * to it become OFFLINE, so they can no longer be booked. RecordDeviceSeen
 * brings them back when the board shows up again. OUT_OF_ORDER lockers are
 * left alone: only an operator clears that state.
 */
final class DetectOfflineDevices
{
    public function __construct(
        private readonly LockerDeviceRepositoryInterface $devices,
        private readonly DeviceLockerRepositoryInterface $deviceLockers,
        private readonly LockerEventRepositoryInterface $events,
    ) {
    }

    /**
     * Returns the number of lockers marked offline.
     */
    public function __invoke(\DateTimeImmutable $now, int $offlineAfterSeconds): int
    {
        $marked = 0;
        foreach ($this->devices->findSilentSince($now->modify(\sprintf('-%d seconds', $offlineAfterSeconds))) as $device) {
            $lockers = $this->deviceLockers->findLockersOfExcept($device, [LockerStatus::OFFLINE, LockerStatus::OUT_OF_ORDER]);
            foreach ($lockers as $locker) {
                $previous = $locker->getStatus();
                $locker->setStatus(LockerStatus::OFFLINE);
                $this->events->save((new LockerEvent())
                    ->setLocker($locker)
                    ->setType(RecordLockerEventCommand::DEVICE_OFFLINE)
                    ->setPayload([
                        'deviceId' => $device->getIdentifier(),
                        'lastSeenAt' => $device->getLastSeenAt()?->format(\DateTimeInterface::ATOM),
                        'previousStatus' => $previous->value,
                    ])
                    ->setOccurredAt($now));
                ++$marked;
            }
            if ($lockers !== []) {
                $this->deviceLockers->saveLockers();
            }
        }

        return $marked;
    }
}
