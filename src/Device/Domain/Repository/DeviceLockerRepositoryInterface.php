<?php

declare(strict_types=1);

namespace App\Device\Domain\Repository;

use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Entity\LockerDevice;
use App\Device\Domain\Exception\InvalidDoorWiring;

/**
 * Lockers seen through the device that drives them.
 */
interface DeviceLockerRepositoryInterface
{
    /**
     * Sets lastSeenAt on every locker wired to the device. Returns the number
     * of lockers updated.
     */
    public function markLockersSeen(LockerDevice $device, \DateTimeImmutable $seenAt): int;

    /**
     * The locker wired to this door of the device, if any.
     */
    public function findLockerOnChannel(LockerDevice $device, int $channel): ?Locker;

    /**
     * Saves the door wiring of a locker.
     *
     * @throws InvalidDoorWiring when another locker took the channel meanwhile
     */
    public function saveWiring(Locker $locker): void;
}
