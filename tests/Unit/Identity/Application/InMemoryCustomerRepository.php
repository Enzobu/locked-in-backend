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

    public function findDeactivatedNotAnonymized(\DateTimeImmutable $deactivatedBefore, int $afterId, int $limit): array
    {
        $found = array_filter(
            $this->customers,
            static fn (Customer $c): bool => $c->isDeleted()
                && !$c->isAnonymized()
                && $c->getDeletedAt() !== null && $c->getDeletedAt() <= $deactivatedBefore
                && (int) $c->getId() > $afterId,
        );
        usort($found, static fn (Customer $a, Customer $b): int => $a->getId() <=> $b->getId());

        return array_slice($found, 0, $limit);
    }
}
