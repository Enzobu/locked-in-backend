<?php

namespace App\Booking\Infrastructure\Doctrine;

use App\Booking\Domain\Repository\LockerLookupInterface;
use App\Booking\Application\ReservationAvailabilityChecker;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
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

    public function findReplacementCandidates(Locker $locker): array
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select('l')
            ->from(Locker::class, 'l')
            ->andWhere('l.lockerBay = :bay')
            ->andWhere('l.id != :id')
            ->andWhere('l.status NOT IN (:unbookable)')
            ->setParameter('bay', $locker->getLockerBay())
            ->setParameter('id', $locker->getId())
            ->setParameter('unbookable', array_map(static fn (LockerStatus $s) => $s->value, ReservationAvailabilityChecker::unbookableStatuses()))
            ->orderBy('l.number', 'ASC')
            ->addOrderBy('l.id', 'ASC');

        if ($locker->getSpecification() !== null) {
            $qb->andWhere('l.specification = :specification')->setParameter('specification', $locker->getSpecification());
        } else {
            $qb->andWhere('l.specification IS NULL');
        }

        return $qb->getQuery()->getResult();
    }
}
