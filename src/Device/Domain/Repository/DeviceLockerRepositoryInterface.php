<?php

declare(strict_types=1);

namespace App\Device\Domain\Repository;

/**
 * Lockers seen through the device that drives them.
 */
interface DeviceLockerRepositoryInterface
{
    /**
     * Sets lastSeenAt on every locker driven by the device. Returns the number
     * of lockers updated.
     */
    public function markLockersSeen(string $deviceId, \DateTimeImmutable $seenAt): int;
}
