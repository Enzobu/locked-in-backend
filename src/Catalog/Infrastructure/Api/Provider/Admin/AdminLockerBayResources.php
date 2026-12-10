<?php

namespace App\Catalog\Infrastructure\Api\Provider\Admin;

use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Infrastructure\Api\Dto\Admin\BayDevicesOutput;
use App\Catalog\Infrastructure\Api\Resource\Admin\AdminLockerBayResource;
use App\Catalog\Infrastructure\Doctrine\Repository\LockerBayRepository;
use App\Device\Application\DevicePresence;

/**
 * Builds the admin bay resources with the presence of their boards (#89),
 * loading the lockers and the boards of a whole page in one query each.
 */
final class AdminLockerBayResources
{
    public function __construct(
        private readonly LockerBayRepository $lockerBays,
        private readonly DevicePresence $presence,
    ) {
    }

    /**
     * @param list<LockerBay> $lockerBays
     *
     * @return list<AdminLockerBayResource>
     */
    public function many(array $lockerBays): array
    {
        $this->lockerBays->loadLockers($lockerBays);
        $devices = $this->lockerBays->devicesOf($lockerBays);

        return array_map(
            fn (LockerBay $lockerBay) => AdminLockerBayResource::fromEntity(
                $lockerBay,
                BayDevicesOutput::fromDevices($devices[(int) $lockerBay->getId()] ?? [], $this->presence),
            ),
            $lockerBays,
        );
    }

    public function one(LockerBay $lockerBay): AdminLockerBayResource
    {
        return $this->many([$lockerBay])[0];
    }
}
