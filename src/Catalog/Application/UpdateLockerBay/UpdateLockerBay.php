<?php

namespace App\Catalog\Application\UpdateLockerBay;

use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;
use App\Catalog\Domain\Repository\LockerBayRepositoryInterface;

/**
 * Renames or moves a locker bay.
 */
final class UpdateLockerBay
{
    public function __construct(
        private readonly LockerBayRepositoryInterface $lockerBays,
    ) {
    }

    /**
     * @throws DuplicateCatalogEntry
     */
    public function __invoke(LockerBay $lockerBay, UpdateLockerBayCommand $command): LockerBay
    {
        if ($command->name !== null) {
            $lockerBay->setName($command->name);
        }
        if ($command->latitude !== null) {
            $lockerBay->setLatitude($command->latitude);
        }
        if ($command->longitude !== null) {
            $lockerBay->setLongitude($command->longitude);
        }
        if ($command->address !== null) {
            $lockerBay->setAddress($command->address);
        }

        $this->lockerBays->save($lockerBay);

        return $lockerBay;
    }
}
