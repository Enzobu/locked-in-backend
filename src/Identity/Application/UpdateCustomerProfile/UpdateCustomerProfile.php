<?php

namespace App\Identity\Application\UpdateCustomerProfile;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Exception\CustomerAnonymized;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Identity\Domain\Port\AccountMailerInterface;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;

/**
 * Updates the profile of a customer. Fields left null in the command are not touched.
 * A new address replaces the customer's current addresses. An email change
 * is notified to the previous address.
 */
final class UpdateCustomerProfile
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly AccountMailerInterface $mailer,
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

        $previousEmail = null;
        if ($command->email !== null) {
            $previousEmail = $this->changeEmail($customer, $command->email);
        }

        if ($command->birthDate !== null) {
            $customer->setBirthDate($command->birthDate);
        }

        if ($command->address !== null) {
            $customer->setAddress($command->address->toAddress());
        }

        if ($command->locale !== null) {
            $customer->setLocale($command->locale);
        }

        $this->customers->save($customer);

        if ($previousEmail !== null) {
            $this->mailer->sendEmailChanged($customer, $previousEmail);
        }

        return $customer;
    }

    /**
     * @return string|null the previous address, null when unchanged
     */
    private function changeEmail(Customer $customer, string $email): ?string
    {
        $email = Customer::normalizeEmail($email);
        $previousEmail = (string) $customer->getEmail();
        if ($email === $previousEmail) {
            return null;
        }

        $owner = $this->customers->findOneByEmail($email);
        if ($owner !== null && $owner !== $customer) {
            throw new EmailAlreadyInUse($email);
        }

        $customer->setEmail($email);

        return $previousEmail;
    }
}
