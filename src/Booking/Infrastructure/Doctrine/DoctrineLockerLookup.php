<?php

namespace App\Booking\Infrastructure\Doctrine;

use App\Booking\Domain\Repository\LockerLookupInterface;
use App\Catalog\Domain\Entity\Locker;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineLockerLookup implements LockerLookupInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function findLocker(int $id): ?Locker
    {
        return $this->entityManager->find(Locker::class, $id);
    }

    public function lockForBooking(Locker $locker): void
    {
        // SELECT … FOR UPDATE on the locker row (prevents double booking).
        $this->entityManager->lock($locker, LockMode::PESSIMISTIC_WRITE);
    }
}
