<?php

namespace App\Identity\Infrastructure\Doctrine\Repository;

use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Company;
use App\Identity\Domain\Entity\Address;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Customer>
 */
class CustomerRepository extends ServiceEntityRepository implements CustomerRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Customer::class);
    }

    public function findOneByEmail(string $email): ?Customer
    {
        return $this->findOneBy(['email' => Customer::normalizeEmail($email)]);
    }

    public function save(Customer $customer): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->persist($customer);

        try {
            $entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            // Two concurrent requests passed the application-level check:
            // the UNIQ_CUSTOMER_EMAIL index has the final word.
            throw new EmailAlreadyInUse((string) $customer->getEmail(), $e);
        }
    }

    public function findDeactivatedNotAnonymized(\DateTimeImmutable $deactivatedBefore, int $afterId, int $limit): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.isDeleted = true')
            ->andWhere('c.deletedAt <= :before')
            ->andWhere('c.anonymizedAt IS NULL')
            ->andWhere('c.id > :afterId')
            ->setParameter('before', $deactivatedBefore)
            ->setParameter('afterId', $afterId)
            ->orderBy('c.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Customer[]
     */
    public function searchByDeletionStatus(bool $deleted, ?string $q = null): array
    {
        $qb = $this->createQueryBuilder('c')
            ->select('DISTINCT c, a')
            ->leftJoin('c.addresses', 'a')->addSelect('a')
            ->andWhere('c.isDeleted = :deleted')
            ->setParameter('deleted', $deleted)
            ->orderBy('c.createdAt', 'DESC');

        if ($q !== null && trim($q) !== '') {
            $qb
                ->andWhere('LOWER(c.email) LIKE :q OR LOWER(c.firstname) LIKE :q OR LOWER(c.lastname) LIKE :q OR LOWER(a.city) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower(trim($q)).'%');
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Customers listed by the admin API, newest first. $scope restricts them to
     * the customers who booked a locker of this company (operators, #61); null
     * means every customer (platform admins).
     *
     * @return Paginator<Customer>
     */
    public function paginateForAdmin(?Company $scope, bool $deleted, ?string $search, int $offset, ?int $limit): Paginator
    {
        $qb = $this->adminQuery($scope)
            ->andWhere('c.isDeleted = :deleted')
            ->setParameter('deleted', $deleted)
            ->orderBy('c.createdAt', 'DESC')
            ->addOrderBy('c.id', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if ($search !== null) {
            $qb->andWhere(sprintf(
                'LOWER(c.email) LIKE :q OR LOWER(c.firstname) LIKE :q OR LOWER(c.lastname) LIKE :q
                 OR EXISTS (SELECT sa.id FROM %s sa WHERE sa.customer = c AND LOWER(sa.city) LIKE :q)',
                Address::class,
            ))->setParameter('q', '%'.mb_strtolower($search).'%');
        }

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }

    /**
     * The customer with this id when it is inside the scope (see paginateForAdmin()).
     */
    public function findOneForAdmin(int $id, ?Company $scope): ?Customer
    {
        return $this->adminQuery($scope)
            ->andWhere('c.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function adminQuery(?Company $scope): QueryBuilder
    {
        $qb = $this->createQueryBuilder('c');

        if ($scope !== null) {
            $qb->andWhere(sprintf(
                'EXISTS (SELECT r.id FROM %s r JOIN r.locker rl JOIN rl.lockerBay rb WHERE r.customer = c AND rb.company = :scope)',
                Reservation::class,
            ))->setParameter('scope', $scope);
        }

        return $qb;
    }
}
