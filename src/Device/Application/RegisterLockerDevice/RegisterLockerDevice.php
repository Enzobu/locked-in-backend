<?php

declare(strict_types=1);

namespace App\Device\Application\RegisterLockerDevice;

use App\Catalog\Domain\Repository\LockerBayRepositoryInterface;
use App\Device\Domain\Entity\LockerDevice;
use App\Device\Domain\Exception\DeviceIdentifierTaken;
use App\Device\Domain\Exception\UnknownDeviceReference;
use App\Device\Domain\Repository\LockerDeviceRepositoryInterface;

/**
 * Registers a locker board installed in a bay. Its lockers are then wired to
 * its doors with WireLockerDoor.
 */
final class RegisterLockerDevice
{
    public function __construct(
        private readonly LockerBayRepositoryInterface $lockerBays,
        private readonly LockerDeviceRepositoryInterface $devices,
    ) {
    }

    /**
     * @throws UnknownDeviceReference|DeviceIdentifierTaken
     */
    public function __invoke(RegisterLockerDeviceCommand $command): LockerDevice
    {
        $lockerBay = $this->lockerBays->findById($command->lockerBayId)
            ?? throw UnknownDeviceReference::of('Locker bay', $command->lockerBayId);

        if ($this->devices->findOneByIdentifier($command->identifier) !== null) {
            throw DeviceIdentifierTaken::of($command->identifier);
        }

        $device = new LockerDevice($command->identifier, $lockerBay);
        $this->devices->save($device);

        return $device;
    }
}
