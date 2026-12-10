<?php

namespace App\Tests\Double\Identity;

use App\Identity\Domain\Entity\AccountToken;
use App\Identity\Domain\Enum\AccountTokenPurpose;
use App\Identity\Domain\Repository\AccountTokenRepositoryInterface;

final class InMemoryAccountTokenRepository implements AccountTokenRepositoryInterface
{
    /** @var list<AccountToken> */
    public array $tokens = [];

    public function findOneByHash(string $tokenHash, AccountTokenPurpose $purpose): ?AccountToken
    {
        foreach ($this->tokens as $token) {
            if ($token->getTokenHash() === $tokenHash && $token->getPurpose() === $purpose) {
                return $token;
            }
        }

        return null;
    }

    public function replace(AccountToken $token): void
    {
        $this->removeFor($token);
        $this->tokens[] = $token;
    }

    public function consume(AccountToken $token): bool
    {
        $found = \in_array($token, $this->tokens, true);
        $this->removeFor($token);

        return $found;
    }

    private function removeFor(AccountToken $token): void
    {
        $this->tokens = array_values(array_filter(
            $this->tokens,
            static fn (AccountToken $t): bool => $t->getAccount() !== $token->getAccount() || $t->getPurpose() !== $token->getPurpose(),
        ));
    }
}
