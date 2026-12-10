<?php

namespace App\Identity\Application\UpdateCustomerProfile;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Exception\CustomerAnonymized;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;

/**
 * Updates the profile of a customer. Fields left null in the command are not touched.
 * A new address replaces the customer's current addresses.
 */
final class UpdateCustomerProfile
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
    ) {
    }

    /**
     * @throws EmailAlreadyInUse|CustomerAnonymized
     */
    public function __invoke(Customer $customer, UpdateCustomerProfileCommand $command): Customer
    {
        if ($customer->isAnonymized()) {
            throw new CustomerAnonymized();
        }

        if ($command->firstname !== null) {
            $customer->setFirstname($command->firstname);
        }

        if ($command->lastname !== null) {
            $customer->setLastname($command->lastname);
        }

        if ($command->email !== null) {
            $this->changeEmail($customer, $command->email);
        }

        if ($command->birthDate !== null) {
            $customer->setBirthDate($command->birthDate);
        }

        if ($command->address !== null) {
            $customer->setAddress($command->address->toAddress());
        }

        $this->customers->save($customer);

        return $customer;
    }

    private function changeEmail(Customer $customer, string $email): void
    {
        $email = Customer::normalizeEmail($email);
        if ($email === $customer->getEmail()) {
            return;
        }

        $owner = $this->customers->findOneByEmail($email);
        if ($owner !== null && $owner !== $customer) {
            throw new EmailAlreadyInUse($email);
        }

        $customer->setEmail($email);
    }
}
