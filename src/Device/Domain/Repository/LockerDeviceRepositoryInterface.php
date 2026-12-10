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
     * @throws DeviceIdentifierTaken
     */
    public function save(LockerDevice $device): void;
}
