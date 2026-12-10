<?php

namespace App\Identity\Application\RequestPasswordReset;

use App\Identity\Application\AccountToken\AccountEmailThrottle;
use App\Identity\Application\AccountToken\AccountTokens;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Enum\AccountTokenPurpose;
use App\Identity\Domain\Enum\AccountType;
use App\Identity\Domain\Port\AccountMailerInterface;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;
use App\Identity\Domain\Repository\UserRepositoryInterface;

/**
 * Forgotten password (#63): emails a one-time link (valid 1 hour) to choose a
 * new password. Unknown and deactivated accounts receive nothing, and the
 * caller always gets the same answer, so the endpoint does not reveal which
 * addresses have an account.
 */
final class RequestPasswordReset
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly UserRepositoryInterface $users,
        private readonly AccountTokens $tokens,
        private readonly AccountMailerInterface $mailer,
        private readonly AccountEmailThrottle $emailThrottle,
    ) {
    }

    public function __invoke(string $email, AccountType $accountType): void
    {
        $email = Customer::normalizeEmail($email);
        $account = match ($accountType) {
            AccountType::CUSTOMER => $this->customers->findOneByEmail($email),
            AccountType::BACK_OFFICE => $this->users->findOneByEmail($email),
        };

        if ($account === null || $account->isDeleted() || !$this->emailThrottle->allows($accountType->value.'-'.$email)) {
            return;
        }

        $this->mailer->sendPasswordReset($account, $this->tokens->issue($account, AccountTokenPurpose::PASSWORD_RESET));
    }
}
