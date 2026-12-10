<?php

declare(strict_types=1);

namespace App\Device\Application\UpdateLockerDevice;

use App\Catalog\Domain\Repository\LockerBayRepositoryInterface;
use App\Device\Domain\Entity\LockerDevice;
use App\Device\Domain\Exception\DeviceInUse;
use App\Device\Domain\Exception\UnknownDeviceReference;
use App\Device\Domain\Repository\DeviceLockerRepositoryInterface;
use App\Device\Domain\Repository\LockerDeviceRepositoryInterface;

/**
 * Configures a board (#89): number of doors, bay where it is installed. The
 * wiring of its lockers must stay valid: no channel a locker is wired to is
 * removed, and a board with wired lockers does not change bay.
 */
final class UpdateLockerDevice
{
    public function __construct(
        private readonly LockerDeviceRepositoryInterface $devices,
        private readonly DeviceLockerRepositoryInterface $deviceLockers,
        private readonly LockerBayRepositoryInterface $lockerBays,
    ) {
    }

    /**
     * @throws UnknownDeviceReference|DeviceInUse
     */
    public function __invoke(LockerDevice $device, UpdateLockerDeviceCommand $command): LockerDevice
    {
        $wired = $this->deviceLockers->findWiredLockers($device);

        if ($command->lockerBayId !== null && $command->lockerBayId !== $device->getLockerBay()->getId()) {
            $lockerBay = $this->lockerBays->findById($command->lockerBayId)
                ?? throw UnknownDeviceReference::of('Locker bay', $command->lockerBayId);
            if ($wired !== []) {
                throw DeviceInUse::wired($device->getIdentifier(), \count($wired));
            }
            $device->moveTo($lockerBay);
        }

        if ($command->channelCount !== null) {
            foreach ($wired as $locker) {
                if ((int) $locker->getChannel() > $command->channelCount) {
                    throw DeviceInUse::channelWired($device->getIdentifier(), (int) $locker->getChannel());
                }
            }
            $device->changeChannelCount($command->channelCount);
        }

        $this->devices->save($device);

        return $device;
    }
}
