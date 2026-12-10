<?php

namespace App\Notification\Domain\Repository;

use App\Identity\Domain\Entity\Customer;
use App\Notification\Domain\Entity\PushDevice;

interface PushDeviceRepositoryInterface
{
    public function findOneByToken(string $token): ?PushDevice;

    /**
     * @return list<PushDevice>
     */
    public function findByCustomerId(int $customerId): array;

    public function hasDevices(Customer $customer): bool;

    public function save(PushDevice $device): void;

    public function remove(PushDevice $device): void;

    /**
     * Forgets every device of the customer (account anonymized).
     */
    public function removeAllOf(Customer $customer): void;
}
