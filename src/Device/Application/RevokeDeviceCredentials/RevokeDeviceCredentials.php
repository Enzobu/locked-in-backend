<?php

declare(strict_types=1);

namespace App\Device\Application\RevokeDeviceCredentials;

use App\Device\Domain\Entity\LockerDevice;
use App\Device\Domain\Port\LockerGatewayInterface;
use App\Device\Domain\Repository\LockerDeviceRepositoryInterface;
use Psr\Clock\ClockInterface;

/**
 * Revokes the secret of a board (#71), lost or stolen: it is disconnected
 * and cannot connect again, and its lockers can no longer be opened, until a
 * new secret is issued (RotateDeviceSecret).
 */
final class RevokeDeviceCredentials
{
    public function __construct(
        private readonly LockerDeviceRepositoryInterface $devices,
        private readonly LockerGatewayInterface $lockerGateway,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(LockerDevice $device): LockerDevice
    {
        $device->revokeCredentials($this->clock->now());
        $this->devices->save($device);
        $this->lockerGateway->disconnect($device->getIdentifier(), LockerGatewayInterface::DISCONNECT_CREDENTIALS_REVOKED);

        return $device;
    }
}
