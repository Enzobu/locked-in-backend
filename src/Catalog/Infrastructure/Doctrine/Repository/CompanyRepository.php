<?php

namespace App\Catalog\Infrastructure\Doctrine\Repository;

use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;
use App\Catalog\Domain\Repository\CompanyRepositoryInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Company>
 */
class CompanyRepository extends ServiceEntityRepository implements CompanyRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Company::class);
    }

    public function findById(int $id): ?Company
    {
        return $this->find($id);
    }

    public function save(Company $company): void
    {
        $this->getEntityManager()->persist($company);

        try {
            $this->getEntityManager()->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw DuplicateCatalogEntry::company($e);
        }
    }

    /**
     * Companies listed by the admin API, by name, optionally searched on name, SIREN or SIRET.
     *
     * @return Paginator<Company>
     */
    public function paginateForAdmin(?string $search, int $offset, ?int $limit): Paginator
    {
        $qb = $this->createQueryBuilder('c')
            ->innerJoin('c.address', 'a')->addSelect('a')
            ->orderBy('c.name', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if ($search !== null) {
            $qb->andWhere('LOWER(c.name) LIKE :q OR c.siren LIKE :q OR c.siret LIKE :q')
                ->setParameter('q', '%'.mb_strtolower($search).'%');
        }

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }
}
