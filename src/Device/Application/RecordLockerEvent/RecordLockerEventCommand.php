<?php

declare(strict_types=1);

namespace App\Device\Application\RecordLockerEvent;

final readonly class RecordLockerEventCommand
{
    public const COMMAND_SENT = 'command_sent';
    public const COMMAND_RESULT = 'command_result';
    public const COMMAND_EXPIRED = 'command_expired';
    public const COMMAND_UNDELIVERABLE = 'command_undeliverable';

    /**
     * @param array<string, mixed> $payload what the device sent, or the command and the reason
     */
    public function __construct(
        public int $lockerId,
        public string $type,
        public array $payload,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
