<?php

namespace App\Identity\Application\ResendEmailVerification;

use App\Identity\Application\AccountToken\AccountEmailThrottle;
use App\Identity\Application\AccountToken\AccountTokens;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Enum\AccountTokenPurpose;
use App\Identity\Domain\Port\AccountMailerInterface;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;

/**
 * Sends a new confirmation link to an account that is not verified yet. Does
 * nothing otherwise; the caller always gets the same answer (#62).
 */
final class ResendEmailVerification
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly AccountTokens $tokens,
        private readonly AccountMailerInterface $mailer,
        private readonly AccountEmailThrottle $emailThrottle,
    ) {
    }

    public function __invoke(string $email): void
    {
        $customer = $this->customers->findOneByEmail(Customer::normalizeEmail($email));
        if ($customer === null || $customer->isEmailVerified() || $customer->isDeleted()) {
            return;
        }

        if ($this->emailThrottle->allows((string) $customer->getEmail())) {
            $this->mailer->sendEmailVerification($customer, $this->tokens->issue($customer, AccountTokenPurpose::EMAIL_VERIFICATION));
        }
    }
}
