<?php

namespace App\Notification\Application\RegisterPushDevice;

use App\Notification\Domain\Entity\PushDevice;
use App\Notification\Domain\Repository\PushDeviceRepositoryInterface;

/**
 * Registers the FCM token of the app installation for the authenticated
 * customer (#93). Idempotent: the app registers its token at each launch and
 * after each login. A token known for another customer moves to this one
 * (same phone, other account), so a device never gets the notifications of
 * an account that logged out of it.
 */
final class RegisterPushDevice
{
    public function __construct(
        private readonly PushDeviceRepositoryInterface $devices,
    ) {
    }

    public function __invoke(RegisterPushDeviceCommand $command): PushDevice
    {
        $now = new \DateTimeImmutable();

        $device = $this->devices->findOneByToken($command->token);
        if ($device === null) {
            $device = new PushDevice($command->customer, $command->token, $command->platform, $now);
        } else {
            $device->register($command->customer, $command->platform, $now);
        }

        $this->devices->save($device);

        return $device;
    }
}
