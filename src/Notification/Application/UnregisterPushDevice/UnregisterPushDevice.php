<?php

namespace App\Notification\Application\UnregisterPushDevice;

use App\Identity\Domain\Entity\Customer;
use App\Notification\Domain\Repository\PushDeviceRepositoryInterface;

/**
 * Forgets a token of the authenticated customer (#93), at logout or when the
 * customer turns notifications off on the device. Idempotent: an unknown
 * token, or one of another customer, changes nothing.
 */
final class UnregisterPushDevice
{
    public function __construct(
        private readonly PushDeviceRepositoryInterface $devices,
    ) {
    }

    public function __invoke(Customer $customer, string $token): void
    {
        $device = $this->devices->findOneByToken($token);
        if ($device === null || $device->getCustomer()->getId() !== $customer->getId()) {
            return;
        }

        $this->devices->remove($device);
    }
}
