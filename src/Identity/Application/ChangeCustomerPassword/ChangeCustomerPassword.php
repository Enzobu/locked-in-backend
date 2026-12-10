<?php

namespace App\Identity\Application\ChangeCustomerPassword;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Exception\InvalidPassword;
use App\Identity\Domain\Exception\SamePassword;
use App\Identity\Domain\Port\AccountMailerInterface;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Password change by the authenticated customer (#64). Revokes every session
 * of the account, the caller's included: the API hands it a new token. The
 * customer is notified by email.
 */
final class ChangeCustomerPassword
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly AccountMailerInterface $mailer,
    ) {
    }

    /**
     * @throws InvalidPassword when the current password does not match
     * @throws SamePassword    when the new password is the current one
     */
    public function __invoke(Customer $customer, ChangeCustomerPasswordCommand $command): Customer
    {
        if (!$this->passwordHasher->isPasswordValid($customer, $command->currentPassword)) {
            throw new InvalidPassword();
        }

        if ($command->newPassword === $command->currentPassword) {
            throw new SamePassword();
        }

        $customer->setPassword($this->passwordHasher->hashPassword($customer, $command->newPassword));
        $customer->revokeSessions();
        $this->customers->save($customer);

        $this->mailer->sendPasswordChanged($customer);

        return $customer;
    }
}
