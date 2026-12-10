<?php

namespace App\Identity\Infrastructure\Doctrine\Repository;

use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Identity\Domain\Repository\UserRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface, UserRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    /**
     * @return User[]
     */
    public function searchByDeletionStatus(bool $deleted, ?string $q = null): array
    {
        $qb = $this->createQueryBuilder('u')
            ->leftJoin('u.company', 'c')->addSelect('c')
            ->andWhere('u.isDeleted = :deleted')
            ->setParameter('deleted', $deleted)
            ->orderBy('u.createdAt', 'DESC');

        if ($q !== null && trim($q) !== '') {
            $qb
                ->andWhere('LOWER(u.email) LIKE :q OR LOWER(u.firstname) LIKE :q OR LOWER(u.lastname) LIKE :q OR LOWER(c.name) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower(trim($q)).'%');
        }

        return $qb->getQuery()->getResult();
    }

    public function findById(int $id): ?User
    {
        return $this->find($id);
    }

    public function findOneByEmail(string $email): ?User
    {
        return $this->findOneBy(['email' => strtolower(trim($email))]);
    }

    public function save(User $user): void
    {
        $this->getEntityManager()->persist($user);

        try {
            $this->getEntityManager()->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw new EmailAlreadyInUse((string) $user->getEmail(), $e);
        }
    }

    /**
     * Back-office users listed by the admin API, newest first.
     *
     * @return Paginator<User>
     */
    public function paginateForAdmin(bool $deleted, ?string $search, int $offset, ?int $limit): Paginator
    {
        $qb = $this->createQueryBuilder('u')
            ->innerJoin('u.company', 'c')->addSelect('c')
            ->andWhere('u.isDeleted = :deleted')
            ->setParameter('deleted', $deleted)
            ->orderBy('u.createdAt', 'DESC')
            ->addOrderBy('u.id', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if ($search !== null) {
            $qb->andWhere('LOWER(u.email) LIKE :q OR LOWER(u.firstname) LIKE :q OR LOWER(u.lastname) LIKE :q OR LOWER(c.name) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower($search).'%');
        }

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }
}
