<?php

declare(strict_types=1);

namespace App\Device\Application\RecordLockerEvent;

final readonly class RecordLockerEventCommand
{
    public const COMMAND_SENT = 'command_sent';
    public const COMMAND_RESULT = 'command_result';
    public const COMMAND_EXPIRED = 'command_expired';
    public const COMMAND_UNDELIVERABLE = 'command_undeliverable';
    // Door sensor (#72).
    public const DOOR_OPENED = 'door_opened';
    public const DOOR_CLOSED = 'door_closed';
    // Board presence (#72).
    public const DEVICE_OFFLINE = 'device_offline';
    public const DEVICE_ONLINE = 'device_online';
    // Alerts (#72): an opening no command explains, a door left open.
    public const ALERT_DOOR_FORCED = 'alert_door_forced';
    public const ALERT_DOOR_LEFT_OPEN = 'alert_door_left_open';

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
