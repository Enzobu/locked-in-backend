<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\ExpireStaleReservations\ExpireStaleReservations;
use App\Booking\Application\LockerStateService;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryReservationRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExpireStaleReservations::class)]
final class ExpireStaleReservationsTest extends TestCase
{
    use BookingFixtures;

    public function testExpiresStalePendingReservationsOnly(): void
    {
        $reservations = new InMemoryReservationRepository();
        $customer = $this->customer();
        $locker = $this->locker()->setStatus(LockerStatus::RESERVED);

        $pending = $reservations->add($this->reservation($customer, $locker, '+1 day', '+1 day 2 hours'));
        $confirmed = $this->reservation($customer, $locker, '+2 days', '+2 days 2 hours');
        $confirmed->confirmPayment();
        $reservations->add($confirmed);

        $expired = (new ExpireStaleReservations($reservations, new LockerStateService($reservations)))(new \DateTimeImmutable('+1 minute'));

        self::assertSame(1, $expired);
        self::assertSame(ReservationStatus::EXPIRED, $pending->getStatus());
        self::assertSame(ReservationStatus::CONFIRMED, $confirmed->getStatus());
        // The confirmed reservation still reserves the locker.
        self::assertSame(LockerStatus::RESERVED, $locker->getStatus());
    }

    public function testFreshPendingReservationsAreKept(): void
    {
        $reservations = new InMemoryReservationRepository();
        $pending = $reservations->add($this->reservation($this->customer(), $this->locker(), '+1 day', '+1 day 2 hours'));

        $expired = (new ExpireStaleReservations($reservations, new LockerStateService($reservations)))(new \DateTimeImmutable('-1 hour'));

        self::assertSame(0, $expired);
        self::assertSame(ReservationStatus::PENDING, $pending->getStatus());
    }
}
