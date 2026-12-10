<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\CompleteEndedReservations\CompleteEndedReservations;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Double\InMemoryReservationRepository;
use App\Tests\Unit\Identity\Application\InMemoryCustomerRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(CompleteEndedReservations::class)]
final class CompleteEndedReservationsTest extends TestCase
{
    use BookingFixtures;

    private InMemoryReservationRepository $reservations;
    private InMemoryPaymentGateway $gateway;
    private CompleteEndedReservations $complete;

    protected function setUp(): void
    {
        $this->reservations = new InMemoryReservationRepository();
        $this->gateway = new InMemoryPaymentGateway();
        $this->complete = new CompleteEndedReservations(
            $this->reservations,
            CloseReservationTest::closer($this->reservations, $this->gateway, new InMemoryCustomerRepository()),
            new NullLogger(),
        );
    }

    private function paid(string $startsAt, string $endsAt, bool $opened): Reservation
    {
        $reservation = $this->reservation($this->customer('cus_1'), $this->locker(1200), $startsAt, $endsAt);
        $reservation->recordPayment('pi_initial', PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $reservation->confirmPayment();
        $reservation->recordPaymentMethod('pm_card');
        if ($opened) {
            $reservation->start();
            $reservation->getLocker()?->setStatus(LockerStatus::OCCUPIED);
        } else {
            $reservation->getLocker()?->setStatus(LockerStatus::RESERVED);
        }

        return $this->reservations->add($reservation);
    }

    public function testAnEndedReservationNeverOpenedIsCompletedWithoutCharge(): void
    {
        $reservation = $this->paid('-3 hours', '-1 minute', opened: false);

        self::assertSame(['unused' => 1, 'overdue' => 0], ($this->complete)(new \DateTimeImmutable()));

        self::assertSame(ReservationStatus::COMPLETED, $reservation->getStatus());
        self::assertEquals($reservation->getEndsAt(), $reservation->getActualEndsAt());
        self::assertSame(0, $reservation->getOvertimeAmountCents());
        self::assertSame([], $this->gateway->calls);
        self::assertSame(LockerStatus::AVAILABLE, $reservation->getLocker()?->getStatus());
    }

    public function testAnActiveReservationIsClosedAfterTheGraceDelayWithItsOvertimeCharged(): void
    {
        $overdue = $this->paid('-5 hours', '-121 minutes', opened: true);
        $withinGrace = $this->paid('-4 hours', '-30 minutes', opened: true);

        self::assertSame(['unused' => 0, 'overdue' => 1], ($this->complete)(new \DateTimeImmutable(), 120));

        self::assertSame(ReservationStatus::COMPLETED, $overdue->getStatus());
        self::assertGreaterThanOrEqual(121, $overdue->getOvertimeMinutes());
        self::assertGreaterThan(0, $overdue->getOvertimeAmountCents());
        self::assertSame(PaymentStatus::SUCCEEDED, $overdue->getOvertimePaymentStatus());
        self::assertSame(LockerStatus::AVAILABLE, $overdue->getLocker()?->getStatus());
        self::assertCount(1, $this->gateway->callsTo('chargeOffSession'));

        self::assertSame(ReservationStatus::ACTIVE, $withinGrace->getStatus());
    }

    public function testReservationsStillRunningAreLeftAlone(): void
    {
        $confirmed = $this->paid('-1 hour', '+1 hour', opened: false);
        $active = $this->paid('-1 hour', '+1 hour', opened: true);

        self::assertSame(['unused' => 0, 'overdue' => 0], ($this->complete)(new \DateTimeImmutable()));

        self::assertSame(ReservationStatus::CONFIRMED, $confirmed->getStatus());
        self::assertSame(ReservationStatus::ACTIVE, $active->getStatus());
    }
}
