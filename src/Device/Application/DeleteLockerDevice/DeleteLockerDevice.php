<?php

declare(strict_types=1);

namespace App\Device\Application\DeleteLockerDevice;

use App\Device\Domain\Entity\LockerDevice;
use App\Device\Domain\Exception\DeviceInUse;
use App\Device\Domain\Port\LockerGatewayInterface;
use App\Device\Domain\Repository\DeviceLockerRepositoryInterface;
use App\Device\Domain\Repository\LockerDeviceRepositoryInterface;

/**
 * Removes a board that is no longer installed (#89): only once no locker is
 * wired to it. Its connection is closed; its past events stay, they only
 * keep its identifier.
 */
final class DeleteLockerDevice
{
    public function __construct(
        private readonly LockerDeviceRepositoryInterface $devices,
        private readonly DeviceLockerRepositoryInterface $deviceLockers,
        private readonly LockerGatewayInterface $lockerGateway,
    ) {
    }

    /**
     * @throws DeviceInUse
     */
    public function __invoke(LockerDevice $device): void
    {
        $wired = $this->deviceLockers->findWiredLockers($device);
        if ($wired !== []) {
            throw DeviceInUse::wired($device->getIdentifier(), \count($wired));
        }

        $identifier = $device->getIdentifier();
        $this->devices->remove($device);
        $this->lockerGateway->disconnect($identifier, LockerGatewayInterface::DISCONNECT_DEVICE_DELETED);
    }
}
