<?php

namespace App\Catalog\Domain\Repository;

use App\Catalog\Domain\Entity\Specification;

/**
 * Specification lookup for the Catalog use cases.
 */
interface SpecificationRepositoryInterface
{
    public function findById(int $id): ?Specification;
}
