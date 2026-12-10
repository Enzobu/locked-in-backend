<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\CreateReservation\CreateReservation;
use App\Booking\Application\CreateReservation\CreateReservationCommand;
use App\Booking\Application\ReservationAvailabilityChecker;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\LockerNotFound;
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

        $reservation = ($this->createReservation)($this->command(7, '2030-01-01 10:00', '2030-01-01 12:00'));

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

        $reservation = ($this->createReservation)($this->command(7, '2030-01-01 10:00', '2030-01-01 12:00', 2400));

        self::assertSame(2400, $reservation->getPlannedAmountCents());
        self::assertSame(PaymentStatus::REQUIRES_PAYMENT_METHOD, $reservation->getPaymentStatus());
    }

    public function testRejectsAnOverlappingSlot(): void
    {
        $this->lockers->add(7, $this->locker());
        ($this->createReservation)($this->command(7, '2030-01-01 10:00', '2030-01-01 12:00'));

        try {
            ($this->createReservation)($this->command(7, '2030-01-01 11:00', '2030-01-01 13:00'));
            self::fail('An overlapping slot must be refused.');
        } catch (SlotAlreadyBooked) {
            self::assertCount(1, $this->reservations->reservations);
        }
    }

    public function testRejectsAnUnknownLocker(): void
    {
        $this->expectException(LockerNotFound::class);
        ($this->createReservation)($this->command(404, '2030-01-01 10:00', '2030-01-01 12:00'));
    }
}
