<?php

declare(strict_types=1);

namespace App\Device\Application\RecordDoorEvent;

final readonly class RecordDoorEventCommand
{
    /**
     * @param string               $type    a door or alert type of RecordLockerEventCommand (DOOR_OPENED, ALERT_DOOR_FORCED…)
     * @param array<string, mixed> $payload details (commanded, openSeconds…)
     */
    public function __construct(
        public string $deviceId,
        public int $channel,
        public string $type,
        public array $payload,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
