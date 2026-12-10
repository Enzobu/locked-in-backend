<?php

namespace App\Catalog\Application\DeleteSpecification;

use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Domain\Exception\SpecificationInUse;
use App\Catalog\Domain\Repository\SpecificationRepositoryInterface;

/**
 * Deletes a specification no locker uses (#89). A specification in use is
 * kept: a locker always has one.
 */
final class DeleteSpecification
{
    public function __construct(
        private readonly SpecificationRepositoryInterface $specifications,
    ) {
    }

    /**
     * @throws SpecificationInUse
     */
    public function __invoke(Specification $specification): void
    {
        $lockers = $this->specifications->countLockers($specification);
        if ($lockers > 0) {
            throw SpecificationInUse::byLockers((string) $specification->getName(), $lockers);
        }

        $this->specifications->remove($specification);
    }
}
