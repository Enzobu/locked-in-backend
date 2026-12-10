<?php

namespace App\Catalog\Domain\Repository;

use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;

/**
 * Persistence contract used by the Catalog and Identity use cases.
 */
interface CompanyRepositoryInterface
{
    public function findById(int $id): ?Company;

    /**
     * Persists the company and flushes the unit of work.
     *
     * @throws DuplicateCatalogEntry when the SIRET or SIREN is already used
     */
    public function save(Company $company): void;
}
