<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Doctrine\Admin;

use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Entity\LockerDevice;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * Locker devices, and the lockers whose door is wired, as read by the admin
 * API. $scope restricts them to one company (operators); null means every
 * company (platform admins).
 */
final class AdminLockerDeviceQuery
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @return Paginator<LockerDevice>
     */
    public function paginate(?Company $scope, ?int $lockerBayId, ?string $search, int $offset, ?int $limit): Paginator
    {
        $qb = $this->devices($scope)
            ->orderBy('b.name', 'ASC')
            ->addOrderBy('d.identifier', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if ($lockerBayId !== null) {
            $qb->andWhere('b.id = :lockerBayId')->setParameter('lockerBayId', $lockerBayId);
        }
        if ($search !== null) {
            $qb->andWhere('LOWER(d.identifier) LIKE :q')->setParameter('q', '%'.mb_strtolower($search).'%');
        }

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }

    public function findDevice(int $id, ?Company $scope): ?LockerDevice
    {
        return $this->devices($scope)
            ->andWhere('d.id = :id')->setParameter('id', $id)
            ->getQuery()->getOneOrNullResult();
    }

    public function findLocker(int $id, ?Company $scope): ?Locker
    {
        $qb = $this->em->createQueryBuilder()
            ->select('l', 'b', 'd')
            ->from(Locker::class, 'l')
            ->innerJoin('l.lockerBay', 'b')
            ->leftJoin('l.device', 'd')
            ->andWhere('l.id = :id')->setParameter('id', $id);

        if ($scope !== null) {
            $qb->andWhere('b.company = :scope')->setParameter('scope', $scope);
        }

        return $qb->getQuery()->getOneOrNullResult();
    }

    private function devices(?Company $scope): QueryBuilder
    {
        $qb = $this->em->createQueryBuilder()
            ->select('d', 'b')
            ->from(LockerDevice::class, 'd')
            ->innerJoin('d.lockerBay', 'b');

        if ($scope !== null) {
            $qb->andWhere('b.company = :scope')->setParameter('scope', $scope);
        }

        return $qb;
    }
}
