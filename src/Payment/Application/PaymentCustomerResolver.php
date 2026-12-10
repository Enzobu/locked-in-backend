<?php

namespace App\Payment\Application;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PaymentGatewayInterface;

/**
 * Returns the customer's id at the payment provider, creating the provider
 * customer on first use.
 */
final class PaymentCustomerResolver
{
    public function __construct(
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly CustomerRepositoryInterface $customers,
    ) {
    }

    /**
     * @throws PaymentGatewayFailure
     */
    public function resolve(Customer $customer): string
    {
        $existing = $customer->getStripeCustomerId();
        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $id = $this->paymentGateway->createCustomer(
            (string) $customer->getEmail(),
            trim((string) $customer->getFirstname().' '.(string) $customer->getLastname()),
        );

        $customer->setStripeCustomerId($id);
        $this->customers->save($customer);

        return $id;
    }
}
