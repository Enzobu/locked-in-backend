<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Infrastructure\WebSocket\Server;

use App\Device\Domain\Enum\LockerEventType;
use App\Device\Infrastructure\WebSocket\Server\DeviceActivityRecorder;

final class InMemoryDeviceActivityRecorder implements DeviceActivityRecorder
{
    /** @var list<array{string, \DateTimeImmutable}> */
    public array $seen = [];

    /** @var list<array{lockerId: int, type: string, payload: array<string, mixed>}> */
    public array $events = [];

    /** @var list<array{deviceId: string, channel: int, type: string, payload: array<string, mixed>}> */
    public array $doorEvents = [];

    /** @var list<string> "<deviceId> <channel> open|closed" */
    public array $doorStates = [];

    /** @var list<\DateTimeImmutable> */
    public array $offlineChecks = [];

    public function deviceSeen(string $deviceId, \DateTimeImmutable $seenAt): void
    {
        $this->seen[] = [$deviceId, $seenAt];
    }

    public function lockerEvent(int $lockerId, LockerEventType $type, array $payload, \DateTimeImmutable $occurredAt): void
    {
        $this->events[] = ['lockerId' => $lockerId, 'type' => $type->value, 'payload' => $payload];
    }

    public function doorEvent(string $deviceId, int $channel, LockerEventType $type, array $payload, \DateTimeImmutable $occurredAt): void
    {
        $this->doorEvents[] = ['deviceId' => $deviceId, 'channel' => $channel, 'type' => $type->value, 'payload' => $payload];
    }

    public function doorState(string $deviceId, int $channel, bool $open, \DateTimeImmutable $at): void
    {
        $this->doorStates[] = $deviceId.' '.$channel.' '.($open ? 'open' : 'closed');
    }

    public function detectOfflineDevices(\DateTimeImmutable $now): void
    {
        $this->offlineChecks[] = $now;
    }

    /**
     * @return list<string> "<type> <channel>"
     */
    public function doorEventTypes(): array
    {
        return array_map(static fn (array $event): string => $event['type'].' '.$event['channel'], $this->doorEvents);
    }

    /**
     * @return list<string>
     */
    public function eventTypes(): array
    {
        return array_column($this->events, 'type');
    }
}
