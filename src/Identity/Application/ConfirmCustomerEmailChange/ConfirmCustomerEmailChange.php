<?php

namespace App\Identity\Application\ConfirmCustomerEmailChange;

use App\Identity\Application\AccountToken\AccountTokens;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Enum\AccountTokenPurpose;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Identity\Domain\Exception\InvalidAccountToken;
use App\Identity\Domain\Port\AccountMailerInterface;
use App\Identity\Domain\Port\PaymentCustomerProfileSyncInterface;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;
use Psr\Clock\ClockInterface;

/**
 * Applies a pending email change with the link sent to the new address
 * (#65, #78), for the authenticated customer who asked for it.
 *
 * The email is the login identifier and is carried by the JWT: every session
 * of the account is revoked, and the API hands the caller a new token. The
 * previous address is notified, and the payment provider's customer updated.
 */
final class ConfirmCustomerEmailChange
{
    public function __construct(
        private readonly AccountTokens $tokens,
        private readonly CustomerRepositoryInterface $customers,
        private readonly AccountMailerInterface $mailer,
        private readonly PaymentCustomerProfileSyncInterface $paymentCustomerProfile,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @throws InvalidAccountToken when the token is unknown, expired, used, of another account, or the change was cancelled
     * @throws EmailAlreadyInUse   when another account took the address in the meantime
     */
    public function __invoke(Customer $customer, string $token): Customer
    {
        $owner = $this->tokens->redeem($token, AccountTokenPurpose::EMAIL_CHANGE);
        $pendingEmail = $customer->getPendingEmail();
        if ($owner !== $customer || $pendingEmail === null || $customer->isDeleted()) {
            throw new InvalidAccountToken();
        }

        $existing = $this->customers->findOneByEmail($pendingEmail);
        if ($existing !== null && $existing !== $customer) {
            $customer->cancelEmailChange();
            $this->customers->save($customer);

            throw new EmailAlreadyInUse($pendingEmail);
        }

        $previousEmail = $customer->confirmEmailChange($this->clock->now());
        $customer->revokeSessions();
        // Throws EmailAlreadyInUse when the address was taken concurrently.
        $this->customers->save($customer);

        $this->mailer->sendEmailChanged($customer, $previousEmail);
        $this->paymentCustomerProfile->sync($customer);

        return $customer;
    }
}
