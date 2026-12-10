<?php

namespace App\Catalog\Application\UpdateLocker;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;
use App\Catalog\Domain\Exception\UnknownCatalogReference;
use App\Catalog\Domain\Repository\LockerRepositoryInterface;
use App\Catalog\Domain\Repository\SpecificationRepositoryInterface;

/**
 * Updates a locker: number, specification, price, hardware id, status. The
 * admin API also uses it to change the price alone.
 */
final class UpdateLocker
{
    public function __construct(
        private readonly SpecificationRepositoryInterface $specifications,
        private readonly LockerRepositoryInterface $lockers,
    ) {
    }

    /**
     * @throws UnknownCatalogReference|DuplicateCatalogEntry
     */
    public function __invoke(Locker $locker, UpdateLockerCommand $command): Locker
    {
        if ($command->specificationId !== null) {
            $locker->setSpecification(
                $this->specifications->findById($command->specificationId)
                    ?? throw UnknownCatalogReference::of('Specification', $command->specificationId),
            );
        }
        if ($command->number !== null) {
            $locker->setNumber($command->number);
        }
        if ($command->priceCents !== null) {
            $locker->setPriceCents($command->priceCents);
        }
        if ($command->hardwareId !== null) {
            // An empty string detaches the locker from its hardware.
            $locker->setHardwareId($command->hardwareId !== '' ? $command->hardwareId : null);
        }
        if ($command->status !== null) {
            $locker->setStatus($command->status);
        }

        $this->lockers->save($locker);

        return $locker;
    }
}
