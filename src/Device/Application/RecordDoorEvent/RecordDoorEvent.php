<?php

declare(strict_types=1);

namespace App\Device\Application\RecordDoorEvent;

use App\Device\Domain\Entity\LockerEvent;
use App\Device\Domain\Repository\DeviceLockerRepositoryInterface;
use App\Device\Domain\Repository\LockerDeviceRepositoryInterface;
use App\Device\Domain\Repository\LockerEventRepositoryInterface;

/**
 * Records what a door sensor reported (#72), or an alert about it, as a
 * LockerEvent on the locker wired to that door. Called by the WebSocket
 * server.
 */
final class RecordDoorEvent
{
    public function __construct(
        private readonly LockerDeviceRepositoryInterface $devices,
        private readonly DeviceLockerRepositoryInterface $deviceLockers,
        private readonly LockerEventRepositoryInterface $events,
    ) {
    }

    /**
     * Returns null when no locker is wired to that door: the event is dropped.
     */
    public function __invoke(RecordDoorEventCommand $command): ?LockerEvent
    {
        $device = $this->devices->findOneByIdentifier($command->deviceId);
        $locker = $device !== null ? $this->deviceLockers->findLockerOnChannel($device, $command->channel) : null;
        if ($locker === null) {
            return null;
        }

        $event = (new LockerEvent())
            ->setLocker($locker)
            ->setType($command->type)
            ->setPayload($command->payload + ['deviceId' => $command->deviceId, 'channel' => $command->channel])
            ->setOccurredAt($command->occurredAt);
        $this->events->save($event);

        return $event;
    }
}
