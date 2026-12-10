<?php

namespace App\Payment\Application;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PaymentGatewayInterface;

/**
 * Returns the customer's id at the payment provider, creating the provider
 * customer on first use. PaymentCustomerProfileSync keeps it up to date.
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

        $email = (string) $customer->getEmail();
        $name = trim((string) $customer->getFirstname().' '.(string) $customer->getLastname());

        // Two concurrent first payments create one provider customer. The key
        // includes the details sent: the provider refuses a key reused with
        // other parameters (the customer changed their email in between).
        $id = $this->paymentGateway->createCustomer(
            $email,
            $name,
            sprintf('customer-%d-%s', (int) $customer->getId(), substr(hash('sha256', $email."\n".$name), 0, 16)),
        );

        $customer->setStripeCustomerId($id);
        $this->customers->save($customer);

        return $id;
    }
}
