<?php

namespace App\Tests\Double\Notification;

use App\Identity\Domain\Entity\Customer;
use App\Notification\Domain\Entity\PushDevice;
use App\Notification\Domain\Repository\PushDeviceRepositoryInterface;

final class InMemoryPushDeviceRepository implements PushDeviceRepositoryInterface
{
    /** @var list<PushDevice> */
    public array $devices = [];

    public function findOneByToken(string $token): ?PushDevice
    {
        foreach ($this->devices as $device) {
            if ($device->getToken() === $token) {
                return $device;
            }
        }

        return null;
    }

    public function findByCustomerId(int $customerId): array
    {
        return array_values(array_filter($this->devices, static fn (PushDevice $d): bool => $d->getCustomer()->getId() === $customerId));
    }

    public function hasDevices(Customer $customer): bool
    {
        return $customer->getId() !== null && $this->findByCustomerId($customer->getId()) !== [];
    }

    public function save(PushDevice $device): void
    {
        if (!in_array($device, $this->devices, true)) {
            $this->devices[] = $device;
        }
    }

    public function remove(PushDevice $device): void
    {
        $this->devices = array_values(array_filter($this->devices, static fn (PushDevice $d): bool => $d !== $device));
    }

    public function removeAllOf(Customer $customer): void
    {
        $this->devices = array_values(array_filter($this->devices, static fn (PushDevice $d): bool => $d->getCustomer() !== $customer));
    }
}
