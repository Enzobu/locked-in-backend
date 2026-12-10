<?php

namespace App\Catalog\Application\CreateLocker;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;
use App\Catalog\Domain\Exception\UnknownCatalogReference;
use App\Catalog\Domain\Repository\LockerBayRepositoryInterface;
use App\Catalog\Domain\Repository\LockerRepositoryInterface;
use App\Catalog\Domain\Repository\SpecificationRepositoryInterface;

/**
 * Creates a locker in an existing bay, with an existing specification.
 */
final class CreateLocker
{
    public function __construct(
        private readonly LockerBayRepositoryInterface $lockerBays,
        private readonly SpecificationRepositoryInterface $specifications,
        private readonly LockerRepositoryInterface $lockers,
    ) {
    }

    /**
     * @throws UnknownCatalogReference|DuplicateCatalogEntry
     */
    public function __invoke(CreateLockerCommand $command): Locker
    {
        $lockerBay = $this->lockerBays->findById($command->lockerBayId)
            ?? throw UnknownCatalogReference::of('Locker bay', $command->lockerBayId);
        $specification = $this->specifications->findById($command->specificationId)
            ?? throw UnknownCatalogReference::of('Specification', $command->specificationId);

        $locker = (new Locker())
            ->setLockerBay($lockerBay)
            ->setNumber($command->number)
            ->setSpecification($specification)
            ->setPriceCents($command->priceCents)
            ->setStatus($command->outOfOrder ? LockerStatus::OUT_OF_ORDER : LockerStatus::AVAILABLE);

        $this->lockers->save($locker);

        return $locker;
    }
}
