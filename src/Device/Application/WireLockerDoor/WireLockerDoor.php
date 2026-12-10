<?php

declare(strict_types=1);

namespace App\Device\Application\WireLockerDoor;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Device\Domain\Exception\InvalidDoorWiring;
use App\Device\Domain\Exception\UnknownDeviceReference;
use App\Device\Domain\Repository\DeviceLockerRepositoryInterface;
use App\Device\Domain\Repository\LockerDeviceRepositoryInterface;

/**
 * Wires a locker to a door of a board of its bay (#70), or unwires it. A
 * locker that is not wired cannot be opened: there is no default device.
 */
final class WireLockerDoor
{
    public function __construct(
        private readonly LockerDeviceRepositoryInterface $devices,
        private readonly DeviceLockerRepositoryInterface $deviceLockers,
    ) {
    }

    /**
     * @throws UnknownDeviceReference|InvalidDoorWiring
     */
    public function __invoke(Locker $locker, WireLockerDoorCommand $command): Locker
    {
        if ($command->deviceId === null || $command->channel === null) {
            $locker->unwire();
            $this->deviceLockers->saveWiring($locker);

            return $locker;
        }

        $device = $this->devices->findById($command->deviceId)
            ?? throw UnknownDeviceReference::of('Device', $command->deviceId);

        if (!self::sameBay($device->getLockerBay(), $locker->getLockerBay())) {
            throw InvalidDoorWiring::otherBay($device->getIdentifier());
        }

        if (!$device->hasChannel($command->channel)) {
            throw InvalidDoorWiring::noSuchChannel($device->getIdentifier(), $command->channel, $device->getChannelCount());
        }

        $current = $this->deviceLockers->findLockerOnChannel($device, $command->channel);
        if ($current !== null && $current !== $locker) {
            throw InvalidDoorWiring::channelTaken($device->getIdentifier(), $command->channel);
        }

        $locker->wireTo($device, $command->channel);
        $this->deviceLockers->saveWiring($locker);

        return $locker;
    }

    private static function sameBay(LockerBay $a, ?LockerBay $b): bool
    {
        return $a === $b || ($b !== null && $a->getId() !== null && $a->getId() === $b->getId());
    }
}
