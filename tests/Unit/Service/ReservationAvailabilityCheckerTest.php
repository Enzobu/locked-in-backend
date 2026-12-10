<?php

namespace App\Tests\Unit\Service;

use App\Booking\Application\ReservationAvailabilityChecker;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Exception\InvalidBookingWindow;
use App\Booking\Domain\Exception\LockerNotBookable;
use App\Booking\Domain\Exception\SlotAlreadyBooked;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Enum\LockerStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReservationAvailabilityChecker::class)]
final class ReservationAvailabilityCheckerTest extends TestCase
{
    private function checker(array $overlaps = []): ReservationAvailabilityChecker
    {
        $repository = $this->createStub(ReservationRepositoryInterface::class);
        $repository->method('findOverlapping')->willReturn($overlaps);

        return new ReservationAvailabilityChecker($repository);
    }

    private function locker(LockerStatus $status = LockerStatus::AVAILABLE, ?int $min = 60, ?int $max = 720): Locker
    {
        $bay = (new LockerBay())->setMinDuration($min)->setMaxDuration($max);

        return (new Locker())->setStatus($status)->setLockerBay($bay);
    }

    private static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-06-30T12:00:00Z');
    }

    private function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time);
    }

    public function testValidBookingPasses(): void
    {
        $this->expectNotToPerformAssertions();
        $this->checker()->assertBookable($this->locker(), $this->at('2026-07-01T10:00:00Z'), $this->at('2026-07-01T11:30:00Z'), self::now());
    }

    public function testOverlapIsRejected(): void
    {
        $this->expectException(SlotAlreadyBooked::class);
        $this->checker([new Reservation()])
            ->assertBookable($this->locker(), $this->at('2026-07-01T10:00:00Z'), $this->at('2026-07-01T11:30:00Z'), self::now());
    }

    public function testOutOfOrderLockerIsRejected(): void
    {
        $this->expectException(LockerNotBookable::class);
        $this->checker()->assertBookable($this->locker(LockerStatus::OUT_OF_ORDER), $this->at('2026-07-01T10:00:00Z'), $this->at('2026-07-01T11:30:00Z'), self::now());
    }

    public function testTooShortIsRejected(): void
    {
        $this->expectException(InvalidBookingWindow::class);
        $this->checker()->assertBookable($this->locker(min: 60), $this->at('2026-07-01T10:00:00Z'), $this->at('2026-07-01T10:30:00Z'), self::now());
    }

    public function testTooLongIsRejected(): void
    {
        $this->expectException(InvalidBookingWindow::class);
        $this->checker()->assertBookable($this->locker(max: 120), $this->at('2026-07-01T10:00:00Z'), $this->at('2026-07-01T15:00:00Z'), self::now());
    }

    public function testEndBeforeStartIsRejected(): void
    {
        $this->expectException(InvalidBookingWindow::class);
        $this->checker()->assertBookable($this->locker(), $this->at('2026-07-01T12:00:00Z'), $this->at('2026-07-01T10:00:00Z'), self::now());
    }

    public function testAStartInThePastIsRejected(): void
    {
        $this->expectException(InvalidBookingWindow::class);
        $this->expectExceptionMessage('startsAt must not be in the past.');
        $this->checker()->assertBookable($this->locker(), $this->at('2026-06-30T11:54:00Z'), $this->at('2026-06-30T13:00:00Z'), self::now());
    }

    public function testAStartWithinTheToleranceIsAccepted(): void
    {
        $this->expectNotToPerformAssertions();
        $this->checker()->assertBookable($this->locker(), $this->at('2026-06-30T11:55:00Z'), $this->at('2026-06-30T13:00:00Z'), self::now());
    }

    public function testAStartTooFarAheadIsRejected(): void
    {
        $this->expectException(InvalidBookingWindow::class);
        $this->expectExceptionMessage('up to 90 days ahead');
        $this->checker()->assertBookable($this->locker(), $this->at('2026-09-28T13:00:00Z'), $this->at('2026-09-28T14:00:00Z'), self::now());
    }

    public function testTheLastDayOfTheHorizonIsAccepted(): void
    {
        $this->expectNotToPerformAssertions();
        $this->checker()->assertBookable($this->locker(), $this->at('2026-09-28T12:00:00Z'), $this->at('2026-09-28T13:00:00Z'), self::now());
    }
}
