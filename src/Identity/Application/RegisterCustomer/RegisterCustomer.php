<?php

namespace App\Identity\Application\RegisterCustomer;

use App\Identity\Application\AccountToken\AccountEmailThrottle;
use App\Identity\Application\AccountToken\AccountTokens;
use App\Identity\Application\Legal\LegalTerms;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Enum\AccountTokenPurpose;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Identity\Domain\Exception\InvalidLegalAcceptance;
use App\Identity\Domain\Port\AccountMailerInterface;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Registration of a customer account (#62).
 *
 * The outcome is only told by email, never to the caller, so the endpoint does
 * not reveal which addresses have an account:
 *
 * - new address: the account is created unverified and a link to confirm the
 *   address is sent. It cannot log in before that;
 * - address already used: nothing is created or changed, and the owner
 *   receives an email with a link to choose a new password. Not overwriting
 *   the existing account (even an unverified one) prevents someone from
 *   pre-registering an address with a password they know.
 *
 * The current version of every legal document must be accepted (#92): the
 * acceptances are recorded with the new account. Checked before anything
 * else, so the answer does not depend on the address either.
 *
 * Input format (email syntax, password length…) is validated by the caller.
 */
final class RegisterCustomer
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly AccountTokens $tokens,
        private readonly AccountMailerInterface $mailer,
        private readonly AccountEmailThrottle $emailThrottle,
        private readonly LegalTerms $legalTerms,
    ) {
    }

    /**
     * @throws InvalidLegalAcceptance when the legal documents in force are not all accepted
     */
    public function __invoke(RegisterCustomerCommand $command): void
    {
        $this->legalTerms->assertCurrentVersions($command->acceptedLegalVersions);

        $email = Customer::normalizeEmail($command->email);

        $customer = (new Customer())
            ->setEmail($email)
            ->setFirstname($command->firstname)
            ->setLastname($command->lastname)
            ->setBirthDate($command->birthDate)
            ->setLocale($command->locale)
            ->setRoles(['ROLE_CUSTOMER']);
        // Hashed in both branches, so the response time does not tell them apart.
        $customer->setPassword($this->passwordHasher->hashPassword($customer, $command->plainPassword));

        $existing = $this->customers->findOneByEmail($email);
        if ($existing !== null) {
            $this->notifyOwner($existing);

            return;
        }

        if ($command->address !== null) {
            $customer->addAddress($command->address->toAddress());
        }

        try {
            $this->customers->save($customer);
        } catch (EmailAlreadyInUse) {
            // Registered concurrently: same answer as an existing address.
            return;
        }

        $this->legalTerms->accept($customer, $command->acceptedLegalVersions, new \DateTimeImmutable());

        if ($this->emailThrottle->allows($email)) {
            $this->mailer->sendEmailVerification($customer, $this->tokens->issue($customer, AccountTokenPurpose::EMAIL_VERIFICATION));
        }
    }

    private function notifyOwner(Customer $existing): void
    {
        if ($existing->isDeleted() || !$this->emailThrottle->allows((string) $existing->getEmail())) {
            return;
        }

        $this->mailer->sendAccountAlreadyExists($existing, $this->tokens->issue($existing, AccountTokenPurpose::PASSWORD_RESET));
    }
}
