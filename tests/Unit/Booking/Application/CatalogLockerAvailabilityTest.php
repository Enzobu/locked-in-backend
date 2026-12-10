<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\CatalogLockerAvailability;
use App\Booking\Application\ReservationAvailabilityChecker;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Catalog\Domain\Enum\LockerUnavailability;
use App\Catalog\Domain\Exception\InvalidAvailabilityWindow;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryReservationRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * #94: Catalog reads the availability of the lockers through its port, with
 * the booking rules of #73 (ReservationAvailabilityChecker).
 */
#[CoversClass(CatalogLockerAvailability::class)]
#[CoversClass(ReservationAvailabilityChecker::class)]
final class CatalogLockerAvailabilityTest extends TestCase
{
    use BookingFixtures;

    private InMemoryReservationRepository $reservations;
    private CatalogLockerAvailability $availability;
    private int $lockerSequence = 0;

    protected function setUp(): void
    {
        $this->reservations = new InMemoryReservationRepository();
        $this->availability = new CatalogLockerAvailability(new ReservationAvailabilityChecker($this->reservations), $this->reservations);
    }

    private function lockerWithId(?int $min = 60, ?int $max = 720): Locker
    {
        $locker = $this->locker(minDuration: $min, maxDuration: $max);
        (new \ReflectionProperty(Locker::class, 'id'))->setValue($locker, ++$this->lockerSequence);

        return $locker;
    }

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time);
    }

    public function testWindowFollowsTheBookingRules(): void
    {
        $now = self::at('2026-06-30T12:00:00Z');

        $this->availability->assertSearchableWindow(self::at('2026-06-30T11:56:00Z'), self::at('2026-06-30T13:00:00Z'), $now);
        $this->availability->assertSearchableWindow(self::at('2026-09-28T11:00:00Z'), self::at('2026-09-28T13:00:00Z'), $now);

        $invalid = [
            'end before start' => ['2026-07-01T12:00:00Z', '2026-07-01T11:00:00Z', 'end'],
            'empty window' => ['2026-07-01T12:00:00Z', '2026-07-01T12:00:00Z', 'end'],
            'more than 5 minutes ago' => ['2026-06-30T11:54:00Z', '2026-06-30T13:00:00Z', 'past'],
            'more than 90 days ahead' => ['2026-09-29T12:01:00Z', '2026-09-29T14:00:00Z', '90 days'],
        ];
        foreach ($invalid as $case => [$start, $end, $message]) {
            try {
                $this->availability->assertSearchableWindow(self::at($start), self::at($end), $now);
                self::fail($case.' accepted');
            } catch (InvalidAvailabilityWindow $e) {
                self::assertStringContainsStringIgnoringCase($message, $e->getMessage(), $case);
            }
        }
    }

    public function testUnbookableStatusesAreTheOnesRefusedByTheBooking(): void
    {
        self::assertSame([LockerStatus::OUT_OF_ORDER, LockerStatus::OFFLINE], $this->availability->unbookableStatuses());
    }

    public function testOnlySlotHoldingReservationsOverlappingTheWindowCount(): void
    {
        $customer = $this->customer();
        $pending = $this->lockerWithId();
        $confirmed = $this->lockerWithId();
        $active = $this->lockerWithId();
        $cancelled = $this->lockerWithId();
        $before = $this->lockerWithId();
        $after = $this->lockerWithId();

        $this->reservations->add($this->reservation($customer, $pending, '2026-07-01T09:00:00Z', '2026-07-01T10:30:00Z'));
        $r = $this->reservation($customer, $confirmed, '2026-07-01T11:00:00Z', '2026-07-01T13:00:00Z');
        $r->confirmPayment();
        $this->reservations->add($r);
        // Two reservations on the same locker: its id is listed once.
        $this->reservations->add($this->reservation($customer, $confirmed, '2026-07-01T10:15:00Z', '2026-07-01T10:45:00Z'));
        $r = $this->reservation($customer, $active, '2026-07-01T08:00:00Z', '2026-07-01T20:00:00Z');
        $r->confirmPayment();
        $r->start();
        $this->reservations->add($r);
        $r = $this->reservation($customer, $cancelled, '2026-07-01T10:00:00Z', '2026-07-01T11:00:00Z');
        $r->cancel(self::at('2026-06-30T12:00:00Z'));
        $this->reservations->add($r);
        // Windows that touch without overlapping.
        $this->reservations->add($this->reservation($customer, $before, '2026-07-01T08:00:00Z', '2026-07-01T10:00:00Z'));
        $this->reservations->add($this->reservation($customer, $after, '2026-07-01T11:00:00Z', '2026-07-01T12:00:00Z'));

        $held = $this->availability->lockersHoldingSlot(self::at('2026-07-01T10:00:00Z'), self::at('2026-07-01T11:00:00Z'));

        self::assertEqualsCanonicalizing([$pending->getId(), $confirmed->getId(), $active->getId()], $held);
    }

    public function testUnavailabilityGivesTheFirstReasonInTheBookingOrder(): void
    {
        $customer = $this->customer();
        $free = $this->lockerWithId();
        $booked = $this->lockerWithId();
        $outOfOrder = $this->lockerWithId()->setStatus(LockerStatus::OUT_OF_ORDER);
        $offline = $this->lockerWithId()->setStatus(LockerStatus::OFFLINE);
        $reservedNow = $this->lockerWithId()->setStatus(LockerStatus::RESERVED);
        $shortBay = $this->lockerWithId(max: 60);
        $bookedAndOffline = $this->lockerWithId()->setStatus(LockerStatus::OFFLINE);

        $this->reservations->add($this->reservation($customer, $booked, '2026-07-01T10:30:00Z', '2026-07-01T11:30:00Z'));
        $this->reservations->add($this->reservation($customer, $bookedAndOffline, '2026-07-01T10:30:00Z', '2026-07-01T11:30:00Z'));

        $result = $this->availability->unavailabilityOf(
            [$free, $booked, $outOfOrder, $offline, $reservedNow, $shortBay, $bookedAndOffline],
            self::at('2026-07-01T10:00:00Z'),
            self::at('2026-07-01T12:00:00Z'),
        );

        self::assertSame([
            $free->getId() => null,
            $booked->getId() => LockerUnavailability::BOOKED,
            $outOfOrder->getId() => LockerUnavailability::OUT_OF_SERVICE,
            $offline->getId() => LockerUnavailability::OUT_OF_SERVICE,
            // RESERVED is the current state; the window is what matters.
            $reservedNow->getId() => null,
            $shortBay->getId() => LockerUnavailability::DURATION_NOT_ALLOWED,
            $bookedAndOffline->getId() => LockerUnavailability::OUT_OF_SERVICE,
        ], $result);
    }

    public function testNoLockerNoQuery(): void
    {
        self::assertSame([], $this->availability->unavailabilityOf([], self::at('2026-07-01T10:00:00Z'), self::at('2026-07-01T12:00:00Z')));
    }
}
