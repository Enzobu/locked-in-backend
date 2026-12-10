<?php

namespace App\Catalog\Infrastructure\Doctrine\Repository;

use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Entity\LockerBay;
use App\Device\Domain\Entity\LockerDevice;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;
use App\Catalog\Domain\Repository\LockerBayRepositoryInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use App\Identity\Domain\Entity\User;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LockerBay>
 */
class LockerBayRepository extends ServiceEntityRepository implements LockerBayRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LockerBay::class);
    }

    /**
     * @return LockerBay[]
     */
    public function findVisibleForBackoffice(User $user, ?string $search = null): array
    {
        $qb = $this->createQueryBuilder('b')
            ->leftJoin('b.company', 'c')->addSelect('c')
            ->leftJoin('b.lockers', 'l')->addSelect('l')
            ->orderBy('b.name', 'ASC');

        if (!in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            $qb
                ->andWhere('b.company = :company')
                ->setParameter('company', $user->getCompany());
        }

        if ($search !== null && trim($search) !== '') {
            $qb
                ->andWhere('LOWER(b.name) LIKE :q OR LOWER(c.name) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower(trim($search)).'%');
        }

        return $qb->getQuery()->getResult();
    }

    public function findOneVisibleForBackoffice(int $id, User $user): ?LockerBay
    {
        $qb = $this->createQueryBuilder('b')
            ->leftJoin('b.company', 'c')->addSelect('c')
            ->leftJoin('b.lockers', 'l')->addSelect('l')
            ->leftJoin('l.specification', 's')->addSelect('s')
            ->andWhere('b.id = :id')
            ->setParameter('id', $id);

        if (!in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            $qb
                ->andWhere('b.company = :company')
                ->setParameter('company', $user->getCompany());
        }

        return $qb->getQuery()->getOneOrNullResult();
    }


    /**
     * The bays with these ids and their company, keyed by id (#94: the search
     * selects and sorts the ids, then loads the page in one query).
     *
     * @param list<int> $ids
     *
     * @return array<int, LockerBay>
     */
    public function findWithCompanyByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $bays = $this->createQueryBuilder('b')
            ->innerJoin('b.company', 'c')->addSelect('c')
            ->andWhere('b.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        $byId = [];
        foreach ($bays as $bay) {
            $byId[(int) $bay->getId()] = $bay;
        }

        return $byId;
    }

    public function findById(int $id): ?LockerBay
    {
        return $this->find($id);
    }

    public function save(LockerBay $lockerBay): void
    {
        $this->getEntityManager()->persist($lockerBay);

        try {
            $this->getEntityManager()->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw DuplicateCatalogEntry::lockerBay($e);
        }
    }

    /**
     * Locker bays listed by the admin API, by name. $scope restricts them to one
     * company (operators); null means every company (platform admins).
     *
     * @return Paginator<LockerBay>
     */
    public function paginateForAdmin(?Company $scope, ?int $companyId, ?string $search, int $offset, ?int $limit): Paginator
    {
        $qb = $this->createQueryBuilder('b')
            ->innerJoin('b.company', 'c')->addSelect('c')
            ->orderBy('b.name', 'ASC')
            ->addOrderBy('b.id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        self::restrictToCompany($qb, $scope);

        if ($companyId !== null) {
            $qb->andWhere('c.id = :companyId')->setParameter('companyId', $companyId);
        }

        if ($search !== null) {
            $qb->andWhere('LOWER(b.name) LIKE :q OR LOWER(c.name) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower($search).'%');
        }

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }

    /**
     * The bay with this id when it is inside the scope (see paginateForAdmin()).
     */
    public function findOneForAdmin(int $id, ?Company $scope): ?LockerBay
    {
        $qb = $this->createQueryBuilder('b')
            ->innerJoin('b.company', 'c')->addSelect('c')
            ->andWhere('b.id = :id')
            ->setParameter('id', $id);

        self::restrictToCompany($qb, $scope);

        return $qb->getQuery()->getOneOrNullResult();
    }

    /**
     * Boards installed in each bay, by bay id (#89): one query for a page.
     *
     * @param list<LockerBay> $lockerBays
     *
     * @return array<int, list<LockerDevice>>
     */
    public function devicesOf(array $lockerBays): array
    {
        if ($lockerBays === []) {
            return [];
        }

        /** @var list<LockerDevice> $devices */
        $devices = $this->getEntityManager()->createQueryBuilder()
            ->select('d')
            ->from(LockerDevice::class, 'd')
            ->andWhere('d.lockerBay IN (:bays)')
            ->setParameter('bays', $lockerBays)
            ->orderBy('d.identifier', 'ASC')
            ->getQuery()
            ->getResult();

        $byBay = [];
        foreach ($devices as $device) {
            $byBay[(int) $device->getLockerBay()->getId()][] = $device;
        }

        return $byBay;
    }

    private static function restrictToCompany(\Doctrine\ORM\QueryBuilder $qb, ?Company $scope): void
    {
        if ($scope !== null) {
            $qb->andWhere('b.company = :scope')->setParameter('scope', $scope);
        }
    }
}
