<?php

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Repository\CustomerRepositoryInterface;

final class InMemoryCustomerRepository implements CustomerRepositoryInterface
{
    /** @var list<Customer> */
    public array $customers = [];

    public int $saveCount = 0;

    public function findOneByEmail(string $email): ?Customer
    {
        foreach ($this->customers as $customer) {
            if ($customer->getEmail() === Customer::normalizeEmail($email)) {
                return $customer;
            }
        }

        return null;
    }

    public function save(Customer $customer): void
    {
        ++$this->saveCount;
        if (!\in_array($customer, $this->customers, true)) {
            $this->customers[] = $customer;
        }
    }
}
