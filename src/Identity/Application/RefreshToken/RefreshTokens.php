<?php

namespace App\Identity\Application\RefreshToken;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\RefreshToken;
use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Enum\AccountType;
use App\Identity\Domain\Exception\InvalidRefreshToken;
use App\Identity\Domain\Repository\RefreshTokenRepositoryInterface;
use Psr\Clock\ClockInterface;

/**
 * Sessions longer than the access token (#67): issue at login, rotate on
 * refresh, revoke on logout. A password change revokes them all through the
 * account's session version; a deactivated account cannot refresh.
 */
final class RefreshTokens
{
    public function __construct(
        private readonly RefreshTokenRepositoryInterface $tokens,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return string the token in clear, given to the client only
     */
    public function issue(Customer|User $account): string
    {
        $plainToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->tokens->add(new RefreshToken($account, self::hash($plainToken), $this->clock->now()));

        return $plainToken;
    }

    /**
     * Uses the token once: returns its account and a new token to replace it.
     *
     * @return array{Customer|User, string}
     *
     * @throws InvalidRefreshToken
     */
    public function rotate(string $plainToken, AccountType $accountType): array
    {
        $token = $this->tokens->findOneByHash(self::hash($plainToken));
        if ($token === null) {
            throw new InvalidRefreshToken();
        }

        $account = $token->getAccount();
        $actualType = $account instanceof Customer ? AccountType::CUSTOMER : AccountType::BACK_OFFICE;
        if ($actualType !== $accountType) {
            throw new InvalidRefreshToken();
        }

        // Deleted first, so a token can never be used twice, even when refused below.
        if (!$this->tokens->delete($token) || !$token->isUsable($this->clock->now()) || $account->isDeleted()) {
            throw new InvalidRefreshToken();
        }

        if ($account instanceof Customer && !$account->isEmailVerified()) {
            throw new InvalidRefreshToken();
        }

        return [$account, $this->issue($account)];
    }

    /**
     * Logout: the token stops working. Unknown tokens are ignored.
     */
    public function revoke(string $plainToken): void
    {
        $token = $this->tokens->findOneByHash(self::hash($plainToken));
        if ($token !== null) {
            $this->tokens->delete($token);
        }
    }

    private static function hash(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }
}
