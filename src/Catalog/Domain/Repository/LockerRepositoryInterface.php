<?php

namespace App\Catalog\Domain\Repository;

use App\Catalog\Domain\Entity\Locker;

/**
 * Locker lookup for the other modules' use cases and adapters, which must not
 * depend on the Doctrine repository (Infrastructure).
 */
interface LockerRepositoryInterface
{
    public function findById(int $id): ?Locker;
}
