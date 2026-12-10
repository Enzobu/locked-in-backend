<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Provider\Admin;

use App\Device\Application\DevicePresence;
use App\Device\Domain\Entity\LockerDevice;
use App\Device\Infrastructure\Api\Resource\Admin\AdminLockerDeviceResource;
use App\Device\Infrastructure\Doctrine\Admin\AdminLockerDeviceQuery;

/**
 * Builds the admin device resources with their presence and their doors
 * (#89), loading the wired lockers of a whole page in one query.
 */
final class AdminLockerDeviceResources
{
    public function __construct(
        private readonly AdminLockerDeviceQuery $query,
        private readonly DevicePresence $presence,
    ) {
    }

    /**
     * @param list<LockerDevice> $devices
     *
     * @return list<AdminLockerDeviceResource>
     */
    public function many(array $devices): array
    {
        $wired = $this->query->wiredLockers($devices);

        return array_map(
            fn (LockerDevice $device) => AdminLockerDeviceResource::fromEntity($device, $this->presence->isOnline($device), $wired[(int) $device->getId()] ?? []),
            $devices,
        );
    }

    public function one(LockerDevice $device, ?string $secret = null): AdminLockerDeviceResource
    {
        $wired = $this->query->wiredLockers([$device]);

        return AdminLockerDeviceResource::fromEntity($device, $this->presence->isOnline($device), $wired[(int) $device->getId()] ?? [], $secret);
    }
}
