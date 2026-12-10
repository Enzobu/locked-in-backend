<?php

declare(strict_types=1);

namespace App\Device\Application;

use App\Device\Domain\Entity\LockerDevice;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Whether a board is online right now (#89), with the same threshold as the
 * offline detection of the WebSocket server (#72, LOCKER_DEVICE_OFFLINE_AFTER):
 * it has credentials and sent a message less than that many seconds ago.
 * Read by the admin API of Device and Catalog, and usable by Booking.
 */
final class DevicePresence
{
    public function __construct(
        private readonly ClockInterface $clock,
        // Seconds without any message after which a board is offline; 0: never offline once seen.
        #[Autowire('%env(int:LOCKER_DEVICE_OFFLINE_AFTER)%')]
        private readonly int $offlineAfterSeconds = 180,
    ) {
    }

    public function isOnline(?LockerDevice $device): bool
    {
        $lastSeenAt = $device?->getLastSeenAt();
        if ($device === null || $lastSeenAt === null || !$device->hasCredentials()) {
            return false;
        }

        return $this->offlineAfterSeconds <= 0
            || $this->clock->now()->getTimestamp() - $lastSeenAt->getTimestamp() < $this->offlineAfterSeconds;
    }

    public function offlineAfterSeconds(): int
    {
        return $this->offlineAfterSeconds;
    }
}
