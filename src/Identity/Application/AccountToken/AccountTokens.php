<?php

namespace App\Identity\Application\AccountToken;

use App\Identity\Domain\Entity\AccountToken;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Enum\AccountTokenPurpose;
use App\Identity\Domain\Exception\InvalidAccountToken;
use App\Identity\Domain\Repository\AccountTokenRepositoryInterface;
use Psr\Clock\ClockInterface;

/**
 * Issues and redeems the one-time tokens sent by email.
 */
final class AccountTokens
{
    public function __construct(
        private readonly AccountTokenRepositoryInterface $tokens,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Creates a token for the account and invalidates the previous ones of the
     * same purpose.
     *
     * @return string the token in clear, to put in the email only
     */
    public function issue(Customer|User $account, AccountTokenPurpose $purpose): string
    {
        $plainToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->tokens->replace(new AccountToken($account, $purpose, AccountToken::hash($plainToken), $this->clock->now()));

        return $plainToken;
    }

    /**
     * Uses the token once and returns its account.
     *
     * @throws InvalidAccountToken when the token is unknown, expired or already used
     */
    public function redeem(string $plainToken, AccountTokenPurpose $purpose): Customer|User
    {
        $token = $this->tokens->findOneByHash(AccountToken::hash($plainToken), $purpose);
        if ($token === null || $token->isExpired($this->clock->now()) || !$this->tokens->consume($token)) {
            throw new InvalidAccountToken();
        }

        return $token->getAccount();
    }
}
