<?php

declare(strict_types=1);

namespace App\Device\Application\RecordDoorState;

use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Repository\DeviceLockerRepositoryInterface;
use App\Device\Domain\Repository\LockerDeviceRepositoryInterface;

/**
 * Keeps the last door state reported by a board on the locker wired to that
 * door (#89), so that the admin API shows it live. Called by the WebSocket
 * server on every change it learns, from a door event or a heartbeat (the
 * first heartbeat after a connection included, unlike the door events).
 */
final class RecordDoorState
{
    public function __construct(
        private readonly LockerDeviceRepositoryInterface $devices,
        private readonly DeviceLockerRepositoryInterface $deviceLockers,
    ) {
    }

    /**
     * Returns the locker whose door state changed, null when nothing changed
     * (unknown board, door without locker, same or older state).
     */
    public function __invoke(RecordDoorStateCommand $command): ?Locker
    {
        $device = $this->devices->findOneByIdentifier($command->deviceId);
        $locker = $device !== null ? $this->deviceLockers->findLockerOnChannel($device, $command->channel) : null;
        if ($locker === null || !$locker->recordDoorState($command->state, $command->at)) {
            return null;
        }

        $this->deviceLockers->saveLockers();

        return $locker;
    }
}
