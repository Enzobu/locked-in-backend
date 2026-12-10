<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

use App\Device\Domain\Enum\LockerEventType;
use App\Device\Application\DetectOfflineDevices\DetectOfflineDevices;
use App\Device\Application\RecordDeviceSeen\RecordDeviceSeen;
use App\Device\Application\RecordDoorEvent\RecordDoorEvent;
use App\Device\Application\RecordDoorEvent\RecordDoorEventCommand;
use App\Device\Application\RecordDoorState\RecordDoorState;
use App\Device\Application\RecordDoorState\RecordDoorStateCommand;
use App\Device\Domain\Enum\DoorState;
use App\Device\Application\RecordDeviceSeen\RecordDeviceSeenCommand;
use App\Device\Application\RecordLockerEvent\RecordLockerEvent;
use App\Device\Application\RecordLockerEvent\RecordLockerEventCommand;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Runs the Device use cases from the long-running server, through the
 * DatabaseGuard: a database error is logged, never stops the server.
 */
final class DoctrineDeviceActivityRecorder implements DeviceActivityRecorder
{
    public function __construct(
        private readonly RecordDeviceSeen $recordDeviceSeen,
        private readonly RecordLockerEvent $recordLockerEvent,
        private readonly RecordDoorEvent $recordDoorEvent,
        private readonly RecordDoorState $recordDoorState,
        private readonly DetectOfflineDevices $detectOfflineDevices,
        private readonly DatabaseGuard $database,
        // Seconds without any message after which a board is offline; 0 disables the detection.
        #[Autowire('%env(int:LOCKER_DEVICE_OFFLINE_AFTER)%')]
        private readonly int $offlineAfterSeconds = 180,
    ) {
    }

    public function deviceSeen(string $deviceId, \DateTimeImmutable $seenAt): void
    {
        $this->database->run('record the lastSeenAt', fn () => ($this->recordDeviceSeen)(new RecordDeviceSeenCommand($deviceId, $seenAt)));
    }

    public function lockerEvent(int $lockerId, LockerEventType $type, array $payload, \DateTimeImmutable $occurredAt): void
    {
        $this->database->run(
            'record the locker event',
            fn () => ($this->recordLockerEvent)(new RecordLockerEventCommand($lockerId, $type, $payload, $occurredAt)),
        );
    }

    public function doorEvent(string $deviceId, int $channel, LockerEventType $type, array $payload, \DateTimeImmutable $occurredAt): void
    {
        $this->database->run(
            'record the door event',
            fn () => ($this->recordDoorEvent)(new RecordDoorEventCommand($deviceId, $channel, $type, $payload, $occurredAt)),
        );
    }

    public function doorState(string $deviceId, int $channel, bool $open, \DateTimeImmutable $at): void
    {
        $this->database->run(
            'record the door state',
            fn () => ($this->recordDoorState)(new RecordDoorStateCommand($deviceId, $channel, $open ? DoorState::OPEN : DoorState::CLOSED, $at)),
        );
    }

    public function detectOfflineDevices(\DateTimeImmutable $now): void
    {
        if ($this->offlineAfterSeconds > 0) {
            $this->database->run('detect the offline devices', fn () => ($this->detectOfflineDevices)($now, $this->offlineAfterSeconds));
        }
    }
}
