<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

/**
 * State the LockerHub keeps for one connection.
 */
final class DeviceSession
{
    // Set once the connection has identified.
    public ?string $deviceId = null;
    public \DateTimeImmutable $lastMessageAt;
    public ?\DateTimeImmutable $lastPingAt = null;
    public ?\DateTimeImmutable $lastSeenRecordedAt = null;

    public function __construct(
        public readonly DeviceConnection $connection,
        public readonly \DateTimeImmutable $connectedAt,
    ) {
        $this->lastMessageAt = $connectedAt;
    }

    public function isIdentified(): bool
    {
        return $this->deviceId !== null;
    }
}
