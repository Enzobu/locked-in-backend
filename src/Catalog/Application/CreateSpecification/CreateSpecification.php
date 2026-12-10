<?php

namespace App\Catalog\Application\CreateSpecification;

use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;
use App\Catalog\Domain\Repository\SpecificationRepositoryInterface;

/**
 * Creates a locker specification: size and features shared by lockers (#89).
 */
final class CreateSpecification
{
    public function __construct(
        private readonly SpecificationRepositoryInterface $specifications,
    ) {
    }

    /**
     * @throws DuplicateCatalogEntry
     */
    public function __invoke(CreateSpecificationCommand $command): Specification
    {
        $specification = (new Specification())
            ->setName($command->name)
            ->setWidth($command->width)
            ->setHeight($command->height)
            ->setDepth($command->depth)
            ->setMaterial($command->material)
            ->setIsRechargeable($command->rechargeable);

        $this->specifications->save($specification);

        return $specification;
    }
}
