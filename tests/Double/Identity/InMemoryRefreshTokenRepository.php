<?php

namespace App\Tests\Double\Identity;

use App\Identity\Domain\Entity\RefreshToken;
use App\Identity\Domain\Repository\RefreshTokenRepositoryInterface;

final class InMemoryRefreshTokenRepository implements RefreshTokenRepositoryInterface
{
    /** @var list<RefreshToken> */
    public array $tokens = [];

    public function findOneByHash(string $tokenHash): ?RefreshToken
    {
        foreach ($this->tokens as $token) {
            if ($token->getTokenHash() === $tokenHash) {
                return $token;
            }
        }

        return null;
    }

    public function add(RefreshToken $token): void
    {
        $this->tokens[] = $token;
    }

    public function delete(RefreshToken $token): bool
    {
        $found = \in_array($token, $this->tokens, true);
        $this->tokens = array_values(array_filter($this->tokens, static fn (RefreshToken $t): bool => $t !== $token));

        return $found;
    }
}
