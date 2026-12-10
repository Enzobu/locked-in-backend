<?php

namespace App\Payment\Application;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Port\PaymentCustomerProfileSyncInterface;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PaymentGatewayInterface;
use Psr\Log\LoggerInterface;

/**
 * Payment side of the Identity port (#78): copies the email, name and phone of
 * a customer to its provider customer, through the payment gateway. Best
 * effort, never throws: the local profile is the reference and the next change
 * sends it again.
 */
final class PaymentCustomerProfileSync implements PaymentCustomerProfileSyncInterface
{
    public function __construct(
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function sync(Customer $customer): void
    {
        $providerCustomerId = $customer->getStripeCustomerId();
        if ($providerCustomerId === null || $providerCustomerId === '' || $customer->isAnonymized()) {
            return;
        }

        try {
            $this->paymentGateway->updateCustomer(
                $providerCustomerId,
                (string) $customer->getEmail(),
                trim((string) $customer->getFirstname().' '.(string) $customer->getLastname()),
                (string) $customer->getPhone(),
            );
        } catch (PaymentGatewayFailure $e) {
            $this->logger->warning('Could not update the payment customer {providerCustomerId}: {message}', [
                'providerCustomerId' => $providerCustomerId,
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }
}
