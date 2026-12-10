<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

use App\Device\Application\RecordDeviceSeen\RecordDeviceSeen;
use App\Device\Application\RecordDeviceSeen\RecordDeviceSeenCommand;
use App\Device\Application\RecordLockerEvent\RecordLockerEvent;
use App\Device\Application\RecordLockerEvent\RecordLockerEventCommand;

/**
 * Runs the Device use cases from the long-running server, through the
 * DatabaseGuard: a database error is logged, never stops the server.
 */
final class DoctrineDeviceActivityRecorder implements DeviceActivityRecorder
{
    public function __construct(
        private readonly RecordDeviceSeen $recordDeviceSeen,
        private readonly RecordLockerEvent $recordLockerEvent,
        private readonly DatabaseGuard $database,
    ) {
    }

    public function deviceSeen(string $deviceId, \DateTimeImmutable $seenAt): void
    {
        $this->database->run('record the lastSeenAt', fn () => ($this->recordDeviceSeen)(new RecordDeviceSeenCommand($deviceId, $seenAt)));
    }

    public function lockerEvent(int $lockerId, string $type, array $payload, \DateTimeImmutable $occurredAt): void
    {
        $this->database->run(
            'record the locker event',
            fn () => ($this->recordLockerEvent)(new RecordLockerEventCommand($lockerId, $type, $payload, $occurredAt)),
        );
    }
}
