<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\CreateReservation\CreateReservation;
use App\Booking\Application\CreateReservation\CreateReservationCommand;
use App\Booking\Application\ReservationAvailabilityChecker;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\InvalidBookingWindow;
use App\Booking\Domain\Exception\LockerNotFound;
use App\Booking\Domain\Exception\OutstandingOvertimeDue;
use App\Booking\Domain\Exception\SlotAlreadyBooked;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\ImmediateTransactionManager;
use App\Tests\Double\InMemoryLockerLookup;
use App\Tests\Double\InMemoryReservationRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CreateReservation::class)]
final class CreateReservationTest extends TestCase
{
    use BookingFixtures;

    private InMemoryLockerLookup $lockers;
    private InMemoryReservationRepository $reservations;
    private ImmediateTransactionManager $transactions;
    private CreateReservation $createReservation;

    protected function setUp(): void
    {
        $this->lockers = new InMemoryLockerLookup();
        $this->reservations = new InMemoryReservationRepository();
        $this->transactions = new ImmediateTransactionManager();
        $this->createReservation = new CreateReservation(
            $this->lockers,
            $this->reservations,
            new ReservationAvailabilityChecker($this->reservations),
            $this->transactions,
        );
    }

    private function command(int $lockerId, string $startsAt, string $endsAt, int $amountCents = 0): CreateReservationCommand
    {
        return new CreateReservationCommand(
            customer: $this->customer(),
            lockerId: $lockerId,
            startsAt: new \DateTimeImmutable($startsAt),
            endsAt: new \DateTimeImmutable($endsAt),
            plannedAmountCents: $amountCents,
            paymentStatus: $amountCents > 0 ? PaymentStatus::REQUIRES_PAYMENT_METHOD : PaymentStatus::UNPAID,
        );
    }

    public function testHoldsTheSlotWithAPendingReservation(): void
    {
        $locker = $this->lockers->add(7, $this->locker());

        $reservation = ($this->createReservation)($this->command(7, 'tomorrow 10:00', 'tomorrow 12:00'));

        self::assertSame(ReservationStatus::PENDING, $reservation->getStatus());
        self::assertSame(PaymentStatus::UNPAID, $reservation->getPaymentStatus());
        self::assertSame(0, $reservation->getPlannedAmountCents());
        self::assertSame('eur', $reservation->getCurrency());
        self::assertSame($locker, $reservation->getLocker());
        self::assertNotNull($reservation->getId());
        self::assertSame(1, $this->transactions->transactions);
        self::assertSame([$locker], $this->lockers->locked);
    }

    public function testKeepsThePriceSetByThePaymentFlow(): void
    {
        $this->lockers->add(7, $this->locker());

        $reservation = ($this->createReservation)($this->command(7, 'tomorrow 10:00', 'tomorrow 12:00', 2400));

        self::assertSame(2400, $reservation->getPlannedAmountCents());
        self::assertSame(PaymentStatus::REQUIRES_PAYMENT_METHOD, $reservation->getPaymentStatus());
    }

    public function testRejectsAnOverlappingSlot(): void
    {
        $this->lockers->add(7, $this->locker());
        ($this->createReservation)($this->command(7, 'tomorrow 10:00', 'tomorrow 12:00'));

        try {
            ($this->createReservation)($this->command(7, 'tomorrow 11:00', 'tomorrow 13:00'));
            self::fail('An overlapping slot must be refused.');
        } catch (SlotAlreadyBooked) {
            self::assertCount(1, $this->reservations->reservations);
        }
    }

    public function testRejectsASlotThatStartedInThePast(): void
    {
        $this->lockers->add(7, $this->locker());

        $this->expectException(InvalidBookingWindow::class);
        $this->expectExceptionMessage('startsAt must not be in the past.');
        ($this->createReservation)($this->command(7, '-1 hour', '+1 hour'));
    }

    public function testAcceptsASlotStartingNow(): void
    {
        $this->lockers->add(7, $this->locker());

        // Sent a few seconds ago by the app: within the tolerance.
        $reservation = ($this->createReservation)($this->command(7, '-2 minutes', '+2 hours'));

        self::assertSame(ReservationStatus::PENDING, $reservation->getStatus());
    }

    public function testRejectsASlotTooFarAhead(): void
    {
        $this->lockers->add(7, $this->locker());

        $this->expectException(InvalidBookingWindow::class);
        ($this->createReservation)($this->command(7, '+91 days', '+91 days 2 hours'));
    }

    public function testRejectsACustomerWithAnUnpaidOvertime(): void
    {
        $locker = $this->lockers->add(7, $this->locker());
        $command = $this->command(7, 'tomorrow 10:00', 'tomorrow 12:00');

        $past = $this->reservation($command->customer, $locker, '-1 day', '-1 day 2 hours');
        $past->confirmPayment();
        $past->start();
        $past->complete(new \DateTimeImmutable('-1 day 3 hours'), 60, 600);
        $past->recordOvertimePayment(null, PaymentStatus::FAILED);
        $this->reservations->add($past);

        try {
            ($this->createReservation)($command);
            self::fail('A customer with an unpaid overtime cannot book.');
        } catch (OutstandingOvertimeDue) {
            self::assertCount(1, $this->reservations->reservations);
        }
    }

    public function testRejectsAnUnknownLocker(): void
    {
        $this->expectException(LockerNotFound::class);
        ($this->createReservation)($this->command(404, 'tomorrow 10:00', 'tomorrow 12:00'));
    }
}
