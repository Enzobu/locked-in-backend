<?php

namespace App\Identity\Application\UpdateCustomerProfile;

use App\Identity\Application\AccountToken\AccountEmailThrottle;
use App\Identity\Application\AccountToken\AccountTokens;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Enum\AccountTokenPurpose;
use App\Identity\Domain\Exception\CustomerAnonymized;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Identity\Domain\Exception\InvalidPassword;
use App\Identity\Domain\Exception\PasswordConfirmationRequired;
use App\Identity\Domain\Port\AccountMailerInterface;
use App\Identity\Domain\Port\PaymentCustomerProfileSyncInterface;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Updates the profile of a customer. Fields left null in the command are not
 * touched; a new address replaces the customer's current addresses.
 *
 * A new email is not applied right away (#65, #78): it needs the current
 * password, becomes the pending email and receives a confirmation link
 * (ConfirmCustomerEmailChange applies it). Until then the customer keeps
 * logging in with the current address. Submitting the current address again
 * cancels a pending change; submitting the pending one sends a new link.
 *
 * The name and phone are copied to the payment provider's customer.
 */
final class UpdateCustomerProfile
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly AccountMailerInterface $mailer,
        private readonly AccountTokens $tokens,
        private readonly AccountEmailThrottle $emailThrottle,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly PaymentCustomerProfileSyncInterface $paymentCustomerProfile,
    ) {
    }

    /**
     * @throws CustomerAnonymized
     * @throws PasswordConfirmationRequired when the email changes without the current password
     * @throws InvalidPassword              when the email changes with a wrong current password
     * @throws EmailAlreadyInUse            when the new email belongs to another account
     */
    public function __invoke(Customer $customer, UpdateCustomerProfileCommand $command): Customer
    {
        if ($customer->isAnonymized()) {
            throw new CustomerAnonymized();
        }

        // Checked first: a refused email change leaves the whole profile unchanged.
        $emailChangeRequested = $command->email !== null && $this->requestEmailChange($customer, $command);

        $before = [$customer->getFirstname(), $customer->getLastname(), $customer->getPhone()];

        if ($command->firstname !== null) {
            $customer->setFirstname($command->firstname);
        }

        if ($command->lastname !== null) {
            $customer->setLastname($command->lastname);
        }

        if ($command->phone !== null) {
            $customer->setPhone($command->phone);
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

        if ($emailChangeRequested && $this->emailThrottle->allows((string) $customer->getPendingEmail())) {
            $this->mailer->sendEmailChangeConfirmation($customer, $this->tokens->issue($customer, AccountTokenPurpose::EMAIL_CHANGE));
        }

        if ($before !== [$customer->getFirstname(), $customer->getLastname(), $customer->getPhone()]) {
            $this->paymentCustomerProfile->sync($customer);
        }

        return $customer;
    }

    /**
     * @return bool true when a confirmation link must be sent to the pending email
     */
    private function requestEmailChange(Customer $customer, UpdateCustomerProfileCommand $command): bool
    {
        $email = Customer::normalizeEmail((string) $command->email);
        if ($email === $customer->getEmail()) {
            // Its link stops working: ConfirmCustomerEmailChange needs a pending email.
            $customer->cancelEmailChange();

            return false;
        }

        if ($command->currentPassword === null || $command->currentPassword === '') {
            throw new PasswordConfirmationRequired();
        }

        if (!$this->passwordHasher->isPasswordValid($customer, $command->currentPassword)) {
            throw new InvalidPassword();
        }

        $owner = $this->customers->findOneByEmail($email);
        if ($owner !== null && $owner !== $customer) {
            throw new EmailAlreadyInUse($email);
        }

        $customer->requestEmailChange($email);

        return true;
    }
}
