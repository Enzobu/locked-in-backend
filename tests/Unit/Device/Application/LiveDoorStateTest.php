<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Application;

use App\Catalog\Domain\Entity\Locker;
use App\Device\Application\DevicePresence;
use App\Device\Application\RecordDoorState\RecordDoorState;
use App\Device\Application\RecordDoorState\RecordDoorStateCommand;
use App\Device\Domain\Enum\DoorState;
use App\Tests\Double\Device\InMemoryLockerDeviceRepository;
use App\Tests\Double\Device\WiredLockers;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Live status of a locker (#89): door state and board presence.
 */
final class LiveDoorStateTest extends TestCase
{
    public function testKeepsTheLastDoorStateOnTheWiredLocker(): void
    {
        $device = WiredLockers::device('board-1');
        $locker = WiredLockers::on($device, 2);
        $repository = (new InMemoryLockerDeviceRepository())->add($device)->addLocker($locker);
        $record = new RecordDoorState($repository, $repository);
        $at = new \DateTimeImmutable('2026-12-10 10:00:00');

        self::assertSame(DoorState::UNKNOWN, $locker->getDoorState());

        self::assertSame($locker, $record(new RecordDoorStateCommand('board-1', 2, DoorState::OPEN, $at)));
        self::assertSame(DoorState::OPEN, $locker->getDoorState());
        self::assertEquals($at, $locker->getDoorStateChangedAt());
        self::assertSame(1, $repository->saves);

        // Same state again, older report, unknown door or board: nothing changes.
        self::assertNull($record(new RecordDoorStateCommand('board-1', 2, DoorState::OPEN, $at->modify('+1 minute'))));
        self::assertNull($record(new RecordDoorStateCommand('board-1', 2, DoorState::CLOSED, $at->modify('-1 minute'))));
        self::assertNull($record(new RecordDoorStateCommand('board-1', 3, DoorState::CLOSED, $at)));
        self::assertNull($record(new RecordDoorStateCommand('board-9', 2, DoorState::CLOSED, $at)));
        self::assertSame(DoorState::OPEN, $locker->getDoorState());
        self::assertSame(1, $repository->saves);

        self::assertSame($locker, $record(new RecordDoorStateCommand('board-1', 2, DoorState::CLOSED, $at->modify('+2 minutes'))));
        self::assertSame(DoorState::CLOSED, $locker->getDoorState());
    }

    public function testAnotherDoorForgetsTheKnownState(): void
    {
        $device = WiredLockers::device('board-1');
        $locker = WiredLockers::on($device, 1);
        $locker->recordDoorState(DoorState::OPEN, new \DateTimeImmutable());

        $locker->wireTo($device, 1);
        self::assertSame(DoorState::OPEN, $locker->getDoorState());

        $locker->wireTo($device, 2);
        self::assertSame(DoorState::UNKNOWN, $locker->getDoorState());
        self::assertNull($locker->getDoorStateChangedAt());

        $locker->recordDoorState(DoorState::CLOSED, new \DateTimeImmutable());
        $locker->unwire();
        self::assertSame(DoorState::UNKNOWN, $locker->getDoorState());
    }

    public function testABoardIsOnlineWhileItTalks(): void
    {
        $clock = new MockClock('2026-12-10 10:00:00');
        $presence = new DevicePresence($clock, 180);
        $device = WiredLockers::device('board-1');

        self::assertFalse($presence->isOnline(null));
        self::assertFalse($presence->isOnline($device), 'never seen');

        $device->markSeen($clock->now());
        self::assertTrue($presence->isOnline($device));

        $clock->sleep(179);
        self::assertTrue($presence->isOnline($device));
        $clock->sleep(1);
        self::assertFalse($presence->isOnline($device));

        // 0 disables the detection: a board seen once stays online.
        self::assertTrue((new DevicePresence($clock, 0))->isOnline($device));

        $device->markSeen($clock->now());
        $device->revokeCredentials($clock->now());
        self::assertFalse($presence->isOnline($device), 'revoked');
        self::assertFalse($presence->isOnline((new Locker())->getDevice()));
    }
}
