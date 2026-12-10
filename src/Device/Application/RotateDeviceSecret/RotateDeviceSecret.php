<?php

declare(strict_types=1);

namespace App\Device\Application\RotateDeviceSecret;

use App\Device\Application\IssuedDeviceCredentials;
use App\Device\Domain\Entity\LockerDevice;
use App\Device\Domain\Port\LockerGatewayInterface;
use App\Device\Domain\Repository\LockerDeviceRepositoryInterface;
use App\Device\Domain\Service\DeviceSecret;
use Psr\Clock\ClockInterface;

/**
 * Issues a new secret to a board (#71): the previous one stops working at
 * once, and the board is disconnected. It reconnects once the new secret is
 * flashed. Also re-enables a revoked board.
 */
final class RotateDeviceSecret
{
    public function __construct(
        private readonly LockerDeviceRepositoryInterface $devices,
        private readonly LockerGatewayInterface $lockerGateway,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(LockerDevice $device): IssuedDeviceCredentials
    {
        $secret = DeviceSecret::generate();
        $device->issueCredentials($secret, $this->clock->now());
        $this->devices->save($device);
        $this->lockerGateway->disconnect($device->getIdentifier(), LockerGatewayInterface::DISCONNECT_SECRET_ROTATED);

        return new IssuedDeviceCredentials($device, $secret);
    }
}
