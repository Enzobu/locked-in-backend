<?php

namespace App\Identity\Application\SetCustomerPassword;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Sets a new password on a customer account, without the current one: used by
 * the back office (support). The customer changes its own password through
 * POST /api/customers/me/password.
 */
final class SetCustomerPassword
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function __invoke(Customer $customer, string $plainPassword): Customer
    {
        $customer->setPassword($this->passwordHasher->hashPassword($customer, $plainPassword));
        $this->customers->save($customer);

        return $customer;
    }
}
