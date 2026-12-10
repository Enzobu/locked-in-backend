<?php

declare(strict_types=1);

namespace App\Device\Domain\Repository;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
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
     * Lockers wired to the device with this status.
     *
     * @return list<Locker>
     */
    public function findLockersOf(LockerDevice $device, LockerStatus $status): array;

    /**
     * Lockers wired to the device whose status is not one of $statuses.
     *
     * @param list<LockerStatus> $statuses
     *
     * @return list<Locker>
     */
    public function findLockersOfExcept(LockerDevice $device, array $statuses): array;

    public function saveLockers(): void;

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

    /**
     * Every locker wired to the device, by channel.
     *
     * @return list<Locker>
     */
    public function findWiredLockers(LockerDevice $device): array;
}
