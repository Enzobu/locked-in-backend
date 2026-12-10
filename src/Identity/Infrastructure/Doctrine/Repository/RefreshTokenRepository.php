<?php

namespace App\Identity\Infrastructure\Doctrine\Repository;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\RefreshToken;
use App\Identity\Domain\Repository\RefreshTokenRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Not a ServiceEntityRepository on purpose: RefreshToken does not declare a
 * repositoryClass, so the entity keeps no dependency on Infrastructure.
 */
final class RefreshTokenRepository implements RefreshTokenRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function findOneByHash(string $tokenHash): ?RefreshToken
    {
        return $this->entityManager->getRepository(RefreshToken::class)->findOneBy(['tokenHash' => $tokenHash]);
    }

    public function add(RefreshToken $token): void
    {
        $account = $token->getAccount();
        // Housekeeping: the expired and revoked tokens of the account go away.
        $this->entityManager->createQueryBuilder()
            ->delete(RefreshToken::class, 't')
            ->where($account instanceof Customer ? 't.customer = :account' : 't.user = :account')
            ->andWhere('t.expiresAt <= :now OR t.sessionVersion <> :version')
            ->setParameter('account', $account)
            ->setParameter('now', new \DateTimeImmutable())
            ->setParameter('version', $account->getSessionVersion())
            ->getQuery()
            ->execute();

        $this->entityManager->persist($token);
        $this->entityManager->flush();
    }

    public function delete(RefreshToken $token): bool
    {
        $deleted = $this->entityManager->createQueryBuilder()
            ->delete(RefreshToken::class, 't')
            ->where('t.id = :id')
            ->setParameter('id', $token->getId())
            ->getQuery()
            ->execute();
        $this->entityManager->detach($token);

        return $deleted === 1;
    }
}
