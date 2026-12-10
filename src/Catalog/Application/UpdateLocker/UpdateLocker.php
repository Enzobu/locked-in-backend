<?php

namespace App\Catalog\Application\UpdateLocker;

use App\Booking\Application\LockerStateService;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;
use App\Catalog\Domain\Exception\UnknownCatalogReference;
use App\Catalog\Domain\Repository\LockerRepositoryInterface;
use App\Catalog\Domain\Repository\SpecificationRepositoryInterface;

/**
 * Updates a locker: number, specification, price, out of order. The
 * admin API also uses it to change the price alone.
 */
final class UpdateLocker
{
    public function __construct(
        private readonly SpecificationRepositoryInterface $specifications,
        private readonly LockerRepositoryInterface $lockers,
        private readonly LockerStateService $lockerState,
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
        if ($command->outOfOrder === true) {
            $locker->setStatus(LockerStatus::OUT_OF_ORDER);
        } elseif ($command->outOfOrder === false && $locker->getStatus() === LockerStatus::OUT_OF_ORDER) {
            // Back in service: the status its reservations give it (#72).
            // OFFLINE is never cleared here: it follows the device presence.
            $locker->setStatus(LockerStatus::AVAILABLE);
            $this->lockerState->recompute($locker);
        }

        $this->lockers->save($locker);

        return $locker;
    }
}
