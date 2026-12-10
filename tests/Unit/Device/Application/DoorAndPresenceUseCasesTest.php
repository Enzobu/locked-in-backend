<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Application;

use App\Device\Domain\Enum\LockerEventType;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Device\Application\DetectOfflineDevices\DetectOfflineDevices;
use App\Device\Application\RecordDoorEvent\RecordDoorEvent;
use App\Device\Application\RecordDoorEvent\RecordDoorEventCommand;
use App\Tests\Double\Device\InMemoryLockerDeviceRepository;
use App\Tests\Double\Device\InMemoryLockerEventRepository;
use App\Tests\Double\Device\WiredLockers;
use PHPUnit\Framework\TestCase;

/**
 * Door events and offline detection (#72).
 */
final class DoorAndPresenceUseCasesTest extends TestCase
{
    private InMemoryLockerDeviceRepository $repository;
    private InMemoryLockerEventRepository $events;

    protected function setUp(): void
    {
        $this->repository = new InMemoryLockerDeviceRepository();
        $this->events = new InMemoryLockerEventRepository();
    }

    public function testADoorEventIsRecordedOnTheLockerWiredToThatDoor(): void
    {
        $device = WiredLockers::device('device-a');
        $locker = WiredLockers::on($device, 2);
        $this->repository->add($device)->addLocker(WiredLockers::on($device, 1), $locker);
        $record = new RecordDoorEvent($this->repository, $this->repository, $this->events);
        $at = new \DateTimeImmutable('2026-12-10 10:00:00');

        $event = $record(new RecordDoorEventCommand('device-a', 2, LockerEventType::DOOR_OPENED, ['commanded' => false], $at));

        self::assertSame($locker, $event?->getLocker());
        self::assertSame(LockerEventType::DOOR_OPENED, $event->getType());
        self::assertSame(['commanded' => false, 'deviceId' => 'device-a', 'channel' => 2], $event->getPayload());
        self::assertSame($at, $event->getOccurredAt());

        // No locker on that door, or an unknown device: dropped.
        self::assertNull($record(new RecordDoorEventCommand('device-a', 3, LockerEventType::DOOR_OPENED, [], $at)));
        self::assertNull($record(new RecordDoorEventCommand('device-z', 1, LockerEventType::DOOR_OPENED, [], $at)));
        self::assertCount(1, $this->events->saved);
    }

    public function testTheLockersOfASilentDeviceGoOffline(): void
    {
        $now = new \DateTimeImmutable('2026-12-10 10:00:00');
        $silent = WiredLockers::device('silent');
        $silent->markSeen($now->modify('-181 seconds'));
        $alive = WiredLockers::device('alive');
        $alive->markSeen($now->modify('-179 seconds'));
        $revoked = WiredLockers::device('revoked');
        $revoked->revokeCredentials($now->modify('-1 day'));

        $reserved = WiredLockers::on($silent, 1)->setStatus(LockerStatus::RESERVED);
        $broken = WiredLockers::on($silent, 2)->setStatus(LockerStatus::OUT_OF_ORDER);
        $alreadyOffline = WiredLockers::on($silent, 3)->setStatus(LockerStatus::OFFLINE);
        $fine = WiredLockers::on($alive, 1);
        $ofRevoked = WiredLockers::on($revoked, 1);
        $this->repository->add($silent, $alive, $revoked)->addLocker($reserved, $broken, $alreadyOffline, $fine, $ofRevoked);

        $marked = (new DetectOfflineDevices($this->repository, $this->repository, $this->events))($now, 180);

        self::assertSame(1, $marked);
        self::assertSame(LockerStatus::OFFLINE, $reserved->getStatus());
        self::assertSame(LockerStatus::OUT_OF_ORDER, $broken->getStatus());
        self::assertSame(LockerStatus::AVAILABLE, $fine->getStatus());
        // A revoked board cannot connect: its lockers fail with device_without_credentials instead.
        self::assertSame(LockerStatus::AVAILABLE, $ofRevoked->getStatus());
        self::assertSame(['device_offline'], $this->events->types());
        self::assertSame('reserved', $this->events->saved[0]->getPayload()['previousStatus']);
    }

    public function testABoardNeverSeenGoesOfflineOnceRegisteredLongEnough(): void
    {
        $device = WiredLockers::device('never-seen');
        $locker = WiredLockers::on($device, 1);
        $this->repository->add($device)->addLocker($locker);
        $detect = new DetectOfflineDevices($this->repository, $this->repository, $this->events);

        $detect($device->getCreatedAt()->modify('+60 seconds'), 180);
        self::assertSame(LockerStatus::AVAILABLE, $locker->getStatus());

        $detect($device->getCreatedAt()->modify('+181 seconds'), 180);
        self::assertSame(LockerStatus::OFFLINE, $locker->getStatus());
    }
}
