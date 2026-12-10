<?php

declare(strict_types=1);

namespace App\Device\Application\RecordDoorEvent;

use App\Device\Domain\Enum\LockerEventType;

final readonly class RecordDoorEventCommand
{
    /**
     * @param array<string, mixed> $payload details (commanded, openSeconds…)
     */
    public function __construct(
        public string $deviceId,
        public int $channel,
        public LockerEventType $type,
        public array $payload,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
