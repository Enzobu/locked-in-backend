<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Infrastructure\WebSocket\Server;

use App\Device\Infrastructure\WebSocket\Server\DeviceActivityRecorder;

final class InMemoryDeviceActivityRecorder implements DeviceActivityRecorder
{
    /** @var list<array{string, \DateTimeImmutable}> */
    public array $seen = [];

    /** @var list<array{lockerId: int, type: string, payload: array<string, mixed>}> */
    public array $events = [];

    public function deviceSeen(string $deviceId, \DateTimeImmutable $seenAt): void
    {
        $this->seen[] = [$deviceId, $seenAt];
    }

    public function lockerEvent(int $lockerId, string $type, array $payload, \DateTimeImmutable $occurredAt): void
    {
        $this->events[] = ['lockerId' => $lockerId, 'type' => $type, 'payload' => $payload];
    }

    /**
     * @return list<string>
     */
    public function eventTypes(): array
    {
        return array_column($this->events, 'type');
    }
}
