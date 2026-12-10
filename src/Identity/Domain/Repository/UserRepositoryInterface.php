<?php

namespace App\Identity\Domain\Repository;

use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Exception\EmailAlreadyInUse;

/**
 * Persistence contract for back-office accounts, used by the Identity use cases.
 */
interface UserRepositoryInterface
{
    public function findOneByEmail(string $email): ?User;

    /**
     * Persists the user and flushes the unit of work.
     *
     * @throws EmailAlreadyInUse when the database rejects a duplicate email (concurrent writes)
     */
    public function save(User $user): void;
}
