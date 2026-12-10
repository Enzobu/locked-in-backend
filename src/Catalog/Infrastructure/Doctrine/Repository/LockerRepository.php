<?php

namespace App\Catalog\Infrastructure\Doctrine\Repository;

use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Device\Domain\Enum\DoorState;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;
use App\Identity\Domain\Entity\User;
use App\Catalog\Domain\Repository\LockerRepositoryInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Locker>
 */
class LockerRepository extends ServiceEntityRepository implements LockerRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Locker::class);
    }

    public function findOneVisibleForBackoffice(int $id, User $user): ?Locker
    {
        $qb = $this->createQueryBuilder('l')
            ->leftJoin('l.lockerBay', 'b')->addSelect('b')
            ->leftJoin('b.company', 'c')->addSelect('c')
            ->leftJoin('l.specification', 's')->addSelect('s')
            ->andWhere('l.id = :id')
            ->setParameter('id', $id);

        if (!in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            $qb
                ->andWhere('b.company = :company')
                ->setParameter('company', $user->getCompany());
        }

        return $qb->getQuery()->getOneOrNullResult();
    }


    public function findById(int $id): ?Locker
    {
        return $this->find($id);
    }

    /**
     * Lockers exposed by the API, in id order, optionally restricted to one bay.
     * The bay, its company and the specification are fetched in the same query.
     *
     * @return Paginator<Locker>
     */
    public function paginateForApi(?int $lockerBayId, int $offset, ?int $limit): Paginator
    {
        $qb = $this->createQueryBuilder('l')
            ->innerJoin('l.lockerBay', 'b')->addSelect('b')
            ->innerJoin('l.specification', 's')->addSelect('s')
            ->leftJoin('b.company', 'c')->addSelect('c')
            ->orderBy('l.id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if ($lockerBayId !== null) {
            $qb->andWhere('b.id = :lockerBayId')->setParameter('lockerBayId', $lockerBayId);
        }

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }

    /**
     * Lockers of a bay with their specification, by number (#94: availability
     * of a bay), optionally restricted to one size or to (non-)rechargeable lockers.
     *
     * @return list<Locker>
     */
    public function findInBay(LockerBay $bay, ?int $specificationId = null, ?bool $rechargeable = null): array
    {
        $qb = $this->createQueryBuilder('l')
            ->innerJoin('l.specification', 's')->addSelect('s')
            ->andWhere('l.lockerBay = :bay')
            ->setParameter('bay', $bay)
            ->orderBy('l.number', 'ASC')
            ->addOrderBy('l.id', 'ASC');

        if ($specificationId !== null) {
            $qb->andWhere('s.id = :specificationId')->setParameter('specificationId', $specificationId);
        }
        if ($rechargeable !== null) {
            $qb->andWhere('s.isRechargeable = :rechargeable')->setParameter('rechargeable', $rechargeable);
        }

        return $qb->getQuery()->getResult();
    }

    public function save(Locker $locker): void
    {
        $this->getEntityManager()->persist($locker);

        try {
            $this->getEntityManager()->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw DuplicateCatalogEntry::locker($e);
        }
    }

    /**
     * Lockers listed by the admin API, by bay then number. $scope restricts them
     * to one company (operators); null means every company (platform admins).
     *
     * @return Paginator<Locker>
     */
    public function paginateForAdmin(
        ?Company $scope,
        ?int $lockerBayId,
        ?LockerStatus $status,
        ?string $search,
        int $offset,
        ?int $limit,
        ?DoorState $doorState = null,
    ): Paginator {
        $qb = $this->adminQuery($scope)
            ->orderBy('b.name', 'ASC')
            ->addOrderBy('l.number', 'ASC')
            ->addOrderBy('l.id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if ($lockerBayId !== null) {
            $qb->andWhere('b.id = :lockerBayId')->setParameter('lockerBayId', $lockerBayId);
        }

        if ($status !== null) {
            $qb->andWhere('l.status = :status')->setParameter('status', $status->value);
        }

        if ($doorState !== null) {
            $qb->andWhere('l.doorState = :doorState')->setParameter('doorState', $doorState->value);
        }

        if ($search !== null) {
            // A number matches the locker number exactly, any text the device identifier partially.
            $condition = 'LOWER(d.identifier) LIKE :q';
            if (ctype_digit($search)) {
                $condition .= ' OR l.number = :number';
                $qb->setParameter('number', (int) $search);
            }
            $qb->andWhere($condition)->setParameter('q', '%'.mb_strtolower($search).'%');
        }

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }

    /**
     * The locker with this id when it is inside the scope (see paginateForAdmin()).
     */
    public function findOneForAdmin(int $id, ?Company $scope): ?Locker
    {
        return $this->adminQuery($scope)
            ->andWhere('l.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function adminQuery(?Company $scope): QueryBuilder
    {
        $qb = $this->createQueryBuilder('l')
            ->innerJoin('l.lockerBay', 'b')->addSelect('b')
            ->innerJoin('b.company', 'c')->addSelect('c')
            ->innerJoin('l.specification', 's')->addSelect('s')
            ->leftJoin('l.device', 'd')->addSelect('d');

        if ($scope !== null) {
            $qb->andWhere('b.company = :scope')->setParameter('scope', $scope);
        }

        return $qb;
    }
}
