<?php

namespace App\Identity\Application\VerifyCustomerEmail;

use App\Identity\Application\AccountToken\AccountTokens;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Enum\AccountTokenPurpose;
use App\Identity\Domain\Exception\InvalidAccountToken;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;
use Psr\Clock\ClockInterface;

/**
 * Confirms the email address of a new account with the link sent at
 * registration. The account can log in afterwards.
 */
final class VerifyCustomerEmail
{
    public function __construct(
        private readonly AccountTokens $tokens,
        private readonly CustomerRepositoryInterface $customers,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @throws InvalidAccountToken
     */
    public function __invoke(string $token): Customer
    {
        $customer = $this->tokens->redeem($token, AccountTokenPurpose::EMAIL_VERIFICATION);
        if (!$customer instanceof Customer || $customer->isDeleted()) {
            throw new InvalidAccountToken();
        }

        $customer->markEmailVerified($this->clock->now());
        $this->customers->save($customer);

        return $customer;
    }
}
