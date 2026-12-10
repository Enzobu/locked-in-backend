<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Application;

use App\Device\Application\RecordDeviceSeen\RecordDeviceSeen;
use App\Device\Application\RecordDeviceSeen\RecordDeviceSeenCommand;
use App\Tests\Double\Device\InMemoryLockerDeviceRepository;
use App\Tests\Double\Device\WiredLockers;
use PHPUnit\Framework\TestCase;

final class RecordDeviceSeenTest extends TestCase
{
    public function testMarksTheDeviceAndItsLockersAsSeen(): void
    {
        $device = WiredLockers::device('device-a');
        $other = WiredLockers::device('device-b');
        $first = WiredLockers::on($device, 1);
        $second = WiredLockers::on($device, 2);
        $elsewhere = WiredLockers::on($other, 1);
        $repository = (new InMemoryLockerDeviceRepository())->add($device, $other)->addLocker($first, $second, $elsewhere);
        $seenAt = new \DateTimeImmutable('2026-12-10 10:00:00');

        $updated = (new RecordDeviceSeen($repository, $repository))(new RecordDeviceSeenCommand('device-a', $seenAt));

        self::assertSame(2, $updated);
        self::assertSame($seenAt, $device->getLastSeenAt());
        self::assertSame($seenAt, $first->getLastSeenAt());
        self::assertSame($seenAt, $second->getLastSeenAt());
        self::assertNull($elsewhere->getLastSeenAt());
        self::assertNull($other->getLastSeenAt());
    }

    public function testAnUnknownDeviceUpdatesNothing(): void
    {
        $repository = new InMemoryLockerDeviceRepository();

        $updated = (new RecordDeviceSeen($repository, $repository))(new RecordDeviceSeenCommand('ghost', new \DateTimeImmutable()));

        self::assertSame(0, $updated);
        self::assertSame(0, $repository->saves);
    }

    public function testLastSeenNeverMovesBackwards(): void
    {
        $device = WiredLockers::device('device-a');
        $repository = (new InMemoryLockerDeviceRepository())->add($device);
        $recordSeen = new RecordDeviceSeen($repository, $repository);

        $recordSeen(new RecordDeviceSeenCommand('device-a', new \DateTimeImmutable('2026-12-10 10:05:00')));
        $recordSeen(new RecordDeviceSeenCommand('device-a', new \DateTimeImmutable('2026-12-10 10:00:00')));

        self::assertEquals(new \DateTimeImmutable('2026-12-10 10:05:00'), $device->getLastSeenAt());
    }
}
