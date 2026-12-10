<?php

namespace App\Catalog\Infrastructure\Doctrine\Repository;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use App\Catalog\Domain\Repository\SpecificationRepositoryInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Specification>
 */
class SpecificationRepository extends ServiceEntityRepository implements SpecificationRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Specification::class);
    }

    public function findById(int $id): ?Specification
    {
        return $this->find($id);
    }

    /**
     * Specifications exposed by the API, in id order.
     *
     * @return Paginator<Specification>
     */
    public function paginateForApi(int $offset, ?int $limit): Paginator
    {
        $query = $this->createQueryBuilder('s')
            ->orderBy('s.id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery();

        return new Paginator($query, fetchJoinCollection: false);
    }

    public function save(Specification $specification): void
    {
        $this->getEntityManager()->persist($specification);

        try {
            $this->getEntityManager()->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw DuplicateCatalogEntry::specification($e);
        }
    }

    public function remove(Specification $specification): void
    {
        $this->getEntityManager()->remove($specification);
        $this->getEntityManager()->flush();
    }

    public function countLockers(Specification $specification): int
    {
        return (int) $this->getEntityManager()->createQueryBuilder()
            ->select('COUNT(l.id)')
            ->from(Locker::class, 'l')
            ->andWhere('l.specification = :specification')
            ->setParameter('specification', $specification)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Specifications listed by the admin API (#89), by name. Specifications
     * are shared by every company: there is no scope.
     *
     * @return Paginator<Specification>
     */
    public function paginateForAdmin(?string $search, int $offset, ?int $limit): Paginator
    {
        $qb = $this->createQueryBuilder('s')
            ->orderBy('s.name', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if ($search !== null) {
            $qb->andWhere('LOWER(s.name) LIKE :q OR LOWER(s.material) LIKE :q')->setParameter('q', '%'.mb_strtolower($search).'%');
        }

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }

    /**
     * Number of lockers using each specification, by specification id.
     *
     * @param list<int> $ids
     *
     * @return array<int, int>
     */
    public function countLockersByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(l.specification) AS id', 'COUNT(l.id) AS lockers')
            ->from(Locker::class, 'l')
            ->andWhere('l.specification IN (:ids)')
            ->setParameter('ids', $ids)
            ->groupBy('l.specification')
            ->getQuery()
            ->getArrayResult();

        $counts = array_fill_keys($ids, 0);
        foreach ($rows as $row) {
            $counts[(int) $row['id']] = (int) $row['lockers'];
        }

        return $counts;
    }
}
