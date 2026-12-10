<?php

namespace App\Catalog\Infrastructure\Doctrine\Repository;

use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\User;
use App\Catalog\Domain\Repository\LockerRepositoryInterface;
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
     *
     * @return Paginator<Locker>
     */
    public function paginateForApi(?int $lockerBayId, int $offset, ?int $limit): Paginator
    {
        $qb = $this->createQueryBuilder('l')
            ->innerJoin('l.lockerBay', 'b')->addSelect('b')
            ->innerJoin('l.specification', 's')->addSelect('s')
            ->leftJoin('b.company', 'c')->addSelect('c')
            ->leftJoin('c.address', 'a')->addSelect('a')
            ->orderBy('l.id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if ($lockerBayId !== null) {
            $qb->andWhere('b.id = :lockerBayId')->setParameter('lockerBayId', $lockerBayId);
        }

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }
}
