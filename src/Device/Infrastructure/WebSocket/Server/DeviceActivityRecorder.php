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

    /**
     * A door event or alert (#72), recorded on the locker wired to that door.
     *
     * @param array<string, mixed> $payload
     */
    public function doorEvent(string $deviceId, int $channel, string $type, array $payload, \DateTimeImmutable $occurredAt): void;

    /**
     * Marks offline the lockers of the boards silent for too long (#72).
     */
    public function detectOfflineDevices(\DateTimeImmutable $now): void;
}
