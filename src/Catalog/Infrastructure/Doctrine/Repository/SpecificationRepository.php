<?php

namespace App\Catalog\Infrastructure\Doctrine\Repository;

use App\Catalog\Domain\Entity\Specification;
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
}
