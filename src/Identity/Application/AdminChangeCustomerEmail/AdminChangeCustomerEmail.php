<?php

namespace App\Identity\Application\AdminChangeCustomerEmail;

use App\Identity\Application\AccountToken\AccountTokens;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Enum\AccountTokenPurpose;
use App\Identity\Domain\Exception\CustomerAnonymized;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Identity\Domain\Port\AccountMailerInterface;
use App\Identity\Domain\Port\PaymentCustomerProfileSyncInterface;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;

/**
 * Email change made by a platform admin for a customer (PATCH
 * /api/admin/customers/{id}, support case: the customer lost access to their
 * mailbox, so the self-service confirmation cannot be used).
 *
 * The email is replaced right away but the new address is not proved: the
 * account goes back to unverified and the new address receives a verification
 * link, as at registration (#65). Every session is revoked, the previous
 * address is notified and the payment provider's customer updated.
 */
final class AdminChangeCustomerEmail
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly AccountTokens $tokens,
        private readonly AccountMailerInterface $mailer,
        private readonly PaymentCustomerProfileSyncInterface $paymentCustomerProfile,
    ) {
    }

    /**
     * @throws CustomerAnonymized|EmailAlreadyInUse
     */
    public function __invoke(Customer $customer, string $email): Customer
    {
        if ($customer->isAnonymized()) {
            throw new CustomerAnonymized();
        }

        $email = Customer::normalizeEmail($email);
        $previousEmail = (string) $customer->getEmail();
        if ($email === $previousEmail) {
            return $customer;
        }

        $owner = $this->customers->findOneByEmail($email);
        if ($owner !== null && $owner !== $customer) {
            throw new EmailAlreadyInUse($email);
        }

        $customer->replaceEmailUnverified($email);
        $customer->revokeSessions();
        $this->customers->save($customer);

        $this->mailer->sendEmailChanged($customer, $previousEmail);
        $this->mailer->sendEmailVerification($customer, $this->tokens->issue($customer, AccountTokenPurpose::EMAIL_VERIFICATION));
        $this->paymentCustomerProfile->sync($customer);

        return $customer;
    }
}
