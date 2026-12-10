<?php

declare(strict_types=1);

namespace App\Device\Domain\Repository;

use App\Device\Domain\Entity\LockerDevice;
use App\Device\Domain\Exception\DeviceIdentifierTaken;

interface LockerDeviceRepositoryInterface
{
    public function findById(int $id): ?LockerDevice;

    public function findOneByIdentifier(string $identifier): ?LockerDevice;

    /**
     * Devices with credentials that sent nothing since $before (#72): seen
     * before it, or never seen and registered before it.
     *
     * @return list<LockerDevice>
     */
    public function findSilentSince(\DateTimeImmutable $before): array;

    /**
     * @throws DeviceIdentifierTaken
     */
    public function save(LockerDevice $device): void;

    public function remove(LockerDevice $device): void;
}
