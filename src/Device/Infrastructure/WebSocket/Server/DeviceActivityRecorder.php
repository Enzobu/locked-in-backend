<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

use App\Device\Domain\Enum\LockerEventType;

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
    public function lockerEvent(int $lockerId, LockerEventType $type, array $payload, \DateTimeImmutable $occurredAt): void;

    /**
     * A door event or alert (#72), recorded on the locker wired to that door.
     *
     * @param array<string, mixed> $payload
     */
    public function doorEvent(string $deviceId, int $channel, LockerEventType $type, array $payload, \DateTimeImmutable $occurredAt): void;

    /**
     * The door is now open or closed (#89): kept on the locker wired to it,
     * for the live status of the admin API.
     */
    public function doorState(string $deviceId, int $channel, bool $open, \DateTimeImmutable $at): void;

    /**
     * Marks offline the lockers of the boards silent for too long (#72).
     */
    public function detectOfflineDevices(\DateTimeImmutable $now): void;
}
