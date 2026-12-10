<?php

namespace App\Identity\Domain\Repository;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Exception\EmailAlreadyInUse;

/**
 * Persistence contract used by the Identity use cases.
 * Implemented by the Doctrine repository in Infrastructure.
 */
interface CustomerRepositoryInterface
{
    public function findOneByEmail(string $email): ?Customer;

    /**
     * Persists the customer and flushes the unit of work.
     *
     * @throws EmailAlreadyInUse when the database rejects a duplicate email (concurrent writes)
     */
    public function save(Customer $customer): void;

    /**
     * Customers deactivated (soft deleted) at or before $deactivatedBefore whose
     * personal data has not been erased yet, by ascending id after $afterId.
     *
     * @return list<Customer>
     */
    public function findDeactivatedNotAnonymized(\DateTimeImmutable $deactivatedBefore, int $afterId, int $limit): array;
}
