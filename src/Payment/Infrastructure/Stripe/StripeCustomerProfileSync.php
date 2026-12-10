<?php

namespace App\Payment\Infrastructure\Stripe;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Port\PaymentCustomerProfileSyncInterface;
use Psr\Log\LoggerInterface;

/**
 * Stripe adapter of the Identity port (#78): copies the email, name and phone
 * of a customer to its Stripe customer. Best effort, never throws: the local
 * profile is the reference and the next change sends it again.
 */
final class StripeCustomerProfileSync implements PaymentCustomerProfileSyncInterface
{
    public function __construct(
        private readonly StripeClient $stripeClient,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function sync(Customer $customer): void
    {
        $stripeCustomerId = $customer->getStripeCustomerId();
        if ($stripeCustomerId === null || $stripeCustomerId === '' || $customer->isAnonymized()) {
            return;
        }

        try {
            $this->stripeClient->updateCustomer($stripeCustomerId, [
                'email' => (string) $customer->getEmail(),
                'name' => trim($customer->getFirstname().' '.$customer->getLastname()),
                'phone' => (string) $customer->getPhone(),
            ]);
        } catch (\Throwable $e) {
            $this->logger->warning('Could not update the Stripe customer {stripeCustomerId}: {message}', [
                'stripeCustomerId' => $stripeCustomerId,
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }
}
