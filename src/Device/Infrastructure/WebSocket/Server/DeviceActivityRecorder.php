<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

/**
 * What the server persists about devices. Failures are the recorder's
 * business: they must never stop the server or a command delivery.
 */
interface DeviceActivityRecorder
{
    public function deviceSeen(string $deviceId, \DateTimeImmutable $seenAt): void;

    /**
     * @param array<string, mixed> $payload
     */
    public function lockerEvent(int $lockerId, string $type, array $payload, \DateTimeImmutable $occurredAt): void;
}
