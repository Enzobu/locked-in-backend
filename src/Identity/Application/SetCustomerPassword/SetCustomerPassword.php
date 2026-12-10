<?php

namespace App\Identity\Application\SetCustomerPassword;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Exception\CustomerAnonymized;
use App\Identity\Domain\Port\AccountMailerInterface;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Sets a new password on a customer account, without the current one: used by
 * the back office (support). The customer changes its own password through
 * POST /api/customers/me/password. Every session of the account is revoked
 * and the customer is notified by email.
 */
final class SetCustomerPassword
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly AccountMailerInterface $mailer,
    ) {
    }

    /**
     * @throws CustomerAnonymized
     */
    public function __invoke(Customer $customer, string $plainPassword): Customer
    {
        if ($customer->isAnonymized()) {
            throw new CustomerAnonymized();
        }

        $customer->setPassword($this->passwordHasher->hashPassword($customer, $plainPassword));
        $customer->revokeSessions();
        $this->customers->save($customer);

        $this->mailer->sendPasswordChanged($customer);

        return $customer;
    }
}
