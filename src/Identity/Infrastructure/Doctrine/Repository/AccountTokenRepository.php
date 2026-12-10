<?php

namespace App\Identity\Infrastructure\Doctrine\Repository;

use App\Identity\Domain\Entity\AccountToken;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Enum\AccountTokenPurpose;
use App\Identity\Domain\Repository\AccountTokenRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Not a ServiceEntityRepository on purpose: AccountToken does not declare a
 * repositoryClass, so the entity keeps no dependency on Infrastructure.
 */
final class AccountTokenRepository implements AccountTokenRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function findOneByHash(string $tokenHash, AccountTokenPurpose $purpose): ?AccountToken
    {
        return $this->entityManager->getRepository(AccountToken::class)->findOneBy([
            'tokenHash' => $tokenHash,
            'purpose' => $purpose,
        ]);
    }

    public function replace(AccountToken $token): void
    {
        $this->deleteFor($token->getAccount(), $token->getPurpose());
        $this->entityManager->persist($token);
        $this->entityManager->flush();
    }

    public function consume(AccountToken $token): bool
    {
        // The row count of a DELETE tells which concurrent request used the token.
        $deleted = $this->entityManager->createQueryBuilder()
            ->delete(AccountToken::class, 't')
            ->where('t.id = :id')
            ->setParameter('id', $token->getId())
            ->getQuery()
            ->execute();

        $this->deleteFor($token->getAccount(), $token->getPurpose());
        $this->entityManager->detach($token);

        return $deleted === 1;
    }

    private function deleteFor(Customer|User $account, AccountTokenPurpose $purpose): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete(AccountToken::class, 't')
            ->where($account instanceof Customer ? 't.customer = :account' : 't.user = :account')
            ->andWhere('t.purpose = :purpose')
            ->setParameter('account', $account)
            ->setParameter('purpose', $purpose)
            ->getQuery()
            ->execute();
    }
}
