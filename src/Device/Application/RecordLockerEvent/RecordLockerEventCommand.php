<?php

declare(strict_types=1);

namespace App\Device\Application\RecordLockerEvent;

use App\Device\Domain\Enum\LockerEventType;

final readonly class RecordLockerEventCommand
{
    /**
     * @param array<string, mixed> $payload what the device sent, or the command and the reason
     */
    public function __construct(
        public int $lockerId,
        public LockerEventType $type,
        public array $payload,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
