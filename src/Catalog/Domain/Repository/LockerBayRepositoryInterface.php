<?php

namespace App\Catalog\Domain\Repository;

use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;

/**
 * Persistence contract used by the Catalog use cases.
 */
interface LockerBayRepositoryInterface
{
    public function findById(int $id): ?LockerBay;

    /**
     * Persists the locker bay and flushes the unit of work.
     *
     * @throws DuplicateCatalogEntry when the company already has a bay with this name
     */
    public function save(LockerBay $lockerBay): void;
}
