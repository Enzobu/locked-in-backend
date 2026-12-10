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

    /** @var array<int, array{open: bool, since: \DateTimeImmutable, alerted: bool}> door states reported by the board, by channel (#72) */
    public array $doors = [];

    /** @var array<int, \DateTimeImmutable> last open command sent, by channel */
    public array $lastOpenCommandAt = [];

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
