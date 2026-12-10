<?php

namespace App\Catalog\Application\UpdateSpecification;

use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;
use App\Catalog\Domain\Repository\SpecificationRepositoryInterface;

/**
 * Updates a locker specification (#89). Every locker using it changes with it.
 */
final class UpdateSpecification
{
    public function __construct(
        private readonly SpecificationRepositoryInterface $specifications,
    ) {
    }

    /**
     * @throws DuplicateCatalogEntry
     */
    public function __invoke(Specification $specification, UpdateSpecificationCommand $command): Specification
    {
        if ($command->name !== null) {
            $specification->setName($command->name);
        }
        if ($command->width !== null) {
            $specification->setWidth($command->width);
        }
        if ($command->height !== null) {
            $specification->setHeight($command->height);
        }
        if ($command->depth !== null) {
            $specification->setDepth($command->depth);
        }
        if ($command->material !== null) {
            $specification->setMaterial($command->material);
        }
        if ($command->rechargeable !== null) {
            $specification->setIsRechargeable($command->rechargeable);
        }

        $this->specifications->save($specification);

        return $specification;
    }
}
