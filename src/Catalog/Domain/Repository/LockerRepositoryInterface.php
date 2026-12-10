<?php

namespace App\Catalog\Domain\Repository;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;

/**
 * Locker lookup for the other modules' use cases and adapters, which must not
 * depend on the Doctrine repository (Infrastructure), and persistence for the
 * Catalog use cases.
 */
interface LockerRepositoryInterface
{
    public function findById(int $id): ?Locker;

    /**
     * Persists the locker and flushes the unit of work.
     *
     * @throws DuplicateCatalogEntry when the number is taken in the bay, or the hardware id elsewhere
     */
    public function save(Locker $locker): void;
}
