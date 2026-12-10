<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Application;

use App\Booking\Application\LockerStateService;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Device\Application\RecordDeviceSeen\RecordDeviceSeen;
use App\Device\Application\RecordDeviceSeen\RecordDeviceSeenCommand;
use App\Tests\Double\Device\InMemoryLockerDeviceRepository;
use App\Tests\Double\Device\InMemoryLockerEventRepository;
use App\Tests\Double\Device\WiredLockers;
use App\Tests\Double\InMemoryReservationRepository;
use PHPUnit\Framework\TestCase;

final class RecordDeviceSeenTest extends TestCase
{
    private InMemoryLockerDeviceRepository $repository;
    private InMemoryLockerEventRepository $events;
    private InMemoryReservationRepository $reservations;
    private RecordDeviceSeen $recordSeen;

    protected function setUp(): void
    {
        $this->repository = new InMemoryLockerDeviceRepository();
        $this->events = new InMemoryLockerEventRepository();
        $this->reservations = new InMemoryReservationRepository();
        $this->recordSeen = new RecordDeviceSeen($this->repository, $this->repository, $this->events, new LockerStateService($this->reservations));
    }

    public function testMarksTheDeviceAndItsLockersAsSeen(): void
    {
        $device = WiredLockers::device('device-a');
        $other = WiredLockers::device('device-b');
        $first = WiredLockers::on($device, 1);
        $second = WiredLockers::on($device, 2);
        $elsewhere = WiredLockers::on($other, 1);
        $this->repository->add($device, $other)->addLocker($first, $second, $elsewhere);
        $seenAt = new \DateTimeImmutable('2026-12-10 10:00:00');

        $updated = ($this->recordSeen)(new RecordDeviceSeenCommand('device-a', $seenAt));

        self::assertSame(2, $updated);
        self::assertSame($seenAt, $device->getLastSeenAt());
        self::assertSame($seenAt, $first->getLastSeenAt());
        self::assertSame($seenAt, $second->getLastSeenAt());
        self::assertNull($elsewhere->getLastSeenAt());
        self::assertNull($other->getLastSeenAt());
        self::assertSame([], $this->events->saved);
    }

    public function testAnUnknownDeviceUpdatesNothing(): void
    {
        $updated = ($this->recordSeen)(new RecordDeviceSeenCommand('ghost', new \DateTimeImmutable()));

        self::assertSame(0, $updated);
        self::assertSame(0, $this->repository->saves);
    }

    public function testLastSeenNeverMovesBackwards(): void
    {
        $device = WiredLockers::device('device-a');
        $this->repository->add($device);

        ($this->recordSeen)(new RecordDeviceSeenCommand('device-a', new \DateTimeImmutable('2026-12-10 10:05:00')));
        ($this->recordSeen)(new RecordDeviceSeenCommand('device-a', new \DateTimeImmutable('2026-12-10 10:00:00')));

        self::assertEquals(new \DateTimeImmutable('2026-12-10 10:05:00'), $device->getLastSeenAt());
    }

    public function testOfflineLockersGetTheStatusTheirReservationsGiveThem(): void
    {
        $device = WiredLockers::device('device-a');
        $free = WiredLockers::on($device, 1)->setStatus(LockerStatus::OFFLINE);
        $occupied = WiredLockers::on($device, 2)->setStatus(LockerStatus::OFFLINE);
        $broken = WiredLockers::on($device, 3)->setStatus(LockerStatus::OUT_OF_ORDER);
        $this->repository->add($device)->addLocker($free, $occupied, $broken);
        $now = new \DateTimeImmutable('2026-12-10 10:00:00');
        $reservation = (new Reservation())->setLocker($occupied)->setStartsAt($now->modify('-1 hour'))->setEndsAt($now->modify('+1 hour'));
        (new \ReflectionProperty(Reservation::class, 'status'))->setValue($reservation, ReservationStatus::ACTIVE);
        $this->reservations->add($reservation);

        ($this->recordSeen)(new RecordDeviceSeenCommand('device-a', $now));

        self::assertSame(LockerStatus::AVAILABLE, $free->getStatus());
        self::assertSame(LockerStatus::OCCUPIED, $occupied->getStatus());
        // Only an operator clears OUT_OF_ORDER.
        self::assertSame(LockerStatus::OUT_OF_ORDER, $broken->getStatus());
        self::assertSame(['device_online', 'device_online'], $this->events->types());
        self::assertSame(['deviceId' => 'device-a', 'status' => 'occupied'], $this->events->saved[1]->getPayload());
    }
}
