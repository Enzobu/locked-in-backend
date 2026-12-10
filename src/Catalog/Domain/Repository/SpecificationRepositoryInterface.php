<?php

namespace App\Catalog\Domain\Repository;

use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;

/**
 * Specification persistence for the Catalog use cases.
 */
interface SpecificationRepositoryInterface
{
    public function findById(int $id): ?Specification;

    /**
     * Persists and flushes.
     *
     * @throws DuplicateCatalogEntry when the name is taken
     */
    public function save(Specification $specification): void;

    public function remove(Specification $specification): void;

    /**
     * Number of lockers using the specification.
     */
    public function countLockers(Specification $specification): int;
}
