<?php

namespace App\Tests\Double\Identity;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Port\PaymentCustomerProfileSyncInterface;

/**
 * Records the profiles sent to the payment provider (email, name, phone).
 */
final class InMemoryPaymentCustomerProfileSync implements PaymentCustomerProfileSyncInterface
{
    /** @var list<array{email: ?string, firstname: ?string, lastname: ?string, phone: ?string}> */
    public array $synced = [];

    public function sync(Customer $customer): void
    {
        $this->synced[] = [
            'email' => $customer->getEmail(),
            'firstname' => $customer->getFirstname(),
            'lastname' => $customer->getLastname(),
            'phone' => $customer->getPhone(),
        ];
    }
}
