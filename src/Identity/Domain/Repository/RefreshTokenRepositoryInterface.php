<?php

namespace App\Identity\Domain\Repository;

use App\Identity\Domain\Entity\RefreshToken;

interface RefreshTokenRepositoryInterface
{
    public function findOneByHash(string $tokenHash): ?RefreshToken;

    /**
     * Stores the token, and deletes the expired or revoked tokens of the same account.
     */
    public function add(RefreshToken $token): void;

    /**
     * @return bool false when the token was already deleted (concurrent use)
     */
    public function delete(RefreshToken $token): bool;
}
