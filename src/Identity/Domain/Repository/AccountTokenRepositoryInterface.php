<?php

namespace App\Identity\Domain\Repository;

use App\Identity\Domain\Entity\AccountToken;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Enum\AccountTokenPurpose;

/**
 * Persistence of the one-time account tokens.
 */
interface AccountTokenRepositoryInterface
{
    public function findOneByHash(string $tokenHash, AccountTokenPurpose $purpose): ?AccountToken;

    /**
     * Stores the token and deletes the previous tokens of the same account and
     * purpose: only the last link sent works.
     */
    public function replace(AccountToken $token): void;

    /**
     * Deletes the token and the other tokens of the same account and purpose.
     *
     * @return bool false when the token was already used (concurrent request)
     */
    public function consume(AccountToken $token): bool;
}
