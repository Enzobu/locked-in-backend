<?php

namespace App\Identity\Application\RegisterCustomer;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Creates a customer account. Input format (email syntax, password length…)
 * is validated by the caller; this use case enforces the business rules.
 */
final class RegisterCustomer
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    /**
     * @throws EmailAlreadyInUse
     */
    public function __invoke(RegisterCustomerCommand $command): Customer
    {
        $email = Customer::normalizeEmail($command->email);
        if ($this->customers->findOneByEmail($email) !== null) {
            throw new EmailAlreadyInUse($email);
        }

        $customer = (new Customer())
            ->setEmail($email)
            ->setFirstname($command->firstname)
            ->setLastname($command->lastname)
            ->setBirthDate($command->birthDate)
            ->setRoles(['ROLE_CUSTOMER']);

        if ($command->address !== null) {
            $customer->addAddress($command->address->toAddress());
        }

        $customer->setPassword($this->passwordHasher->hashPassword($customer, $command->plainPassword));

        $this->customers->save($customer);

        return $customer;
    }
}
