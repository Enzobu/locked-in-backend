<?php

namespace App\Tests\Unit\Payment\Application;

use App\Booking\Application\LockerStateService;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Payment\Application\HandlePaymentEvent\HandlePaymentEvent;
use App\Payment\Application\HandlePaymentEvent\HandlePaymentEventCommand;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryReservationRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HandlePaymentEvent::class)]
final class HandlePaymentEventTest extends TestCase
{
    use BookingFixtures;

    private InMemoryReservationRepository $reservations;
    private HandlePaymentEvent $handle;

    protected function setUp(): void
    {
        $this->reservations = new InMemoryReservationRepository();
        $this->handle = new HandlePaymentEvent($this->reservations, new LockerStateService($this->reservations));
    }

    private function pendingReservation(string $startsAt = '+1 day', string $endsAt = '+1 day 2 hours'): Reservation
    {
        $reservation = $this->reservation($this->customer(), $this->locker(), $startsAt, $endsAt);
        $reservation->recordPayment('pi_initial', PaymentStatus::REQUIRES_PAYMENT_METHOD);

        return $this->reservations->add($reservation);
    }

    private function event(string $type, string $paymentId, ?string $status, ?string $flow = 'initial', ?int $reservationId = null): bool
    {
        return ($this->handle)(new HandlePaymentEventCommand($type, $paymentId, $status, $flow, $reservationId));
    }

    public function testASucceededPaymentConfirmsTheReservationAndReservesTheLocker(): void
    {
        $reservation = $this->pendingReservation();

        self::assertTrue($this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded', reservationId: $reservation->getId()));

        self::assertSame(ReservationStatus::CONFIRMED, $reservation->getStatus());
        self::assertSame(PaymentStatus::SUCCEEDED, $reservation->getPaymentStatus());
        self::assertSame(LockerStatus::RESERVED, $reservation->getLocker()?->getStatus());
    }

    public function testTheLockerIsOccupiedWhenTheSlotCoversNow(): void
    {
        $reservation = $this->pendingReservation('-1 hour', '+1 hour');

        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded');

        self::assertSame(LockerStatus::OCCUPIED, $reservation->getLocker()?->getStatus());
    }

    public function testReplayingAnEventChangesNothing(): void
    {
        $reservation = $this->pendingReservation();
        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded');

        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded');

        self::assertSame(ReservationStatus::CONFIRMED, $reservation->getStatus());
    }

    /**
     * #82: a late or replayed success must not reopen a closed reservation.
     */
    public function testALateSuccessDoesNotReopenACompletedReservation(): void
    {
        $reservation = $this->pendingReservation();
        $reservation->confirmPayment();
        $reservation->complete(new \DateTimeImmutable(), 0, 0);

        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded');

        self::assertSame(ReservationStatus::COMPLETED, $reservation->getStatus());
    }

    public function testASuccessNeverResurrectsAnExpiredReservation(): void
    {
        $reservation = $this->pendingReservation();
        $reservation->expire();

        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded');

        self::assertSame(ReservationStatus::EXPIRED, $reservation->getStatus());
    }

    public function testAFailedPaymentCancelsTheReservationAndFreesTheLocker(): void
    {
        $reservation = $this->pendingReservation();
        $reservation->getLocker()?->setStatus(LockerStatus::RESERVED);

        $this->event(HandlePaymentEvent::PAYMENT_FAILED, 'pi_initial', 'requires_payment_method');

        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(PaymentStatus::REQUIRES_PAYMENT_METHOD, $reservation->getPaymentStatus());
        self::assertSame(LockerStatus::AVAILABLE, $reservation->getLocker()?->getStatus());
    }

    public function testAnOvertimeEventOnlyUpdatesTheOvertimeStatus(): void
    {
        $reservation = $this->pendingReservation();
        $reservation->confirmPayment();
        $reservation->complete(new \DateTimeImmutable(), 40, 900);
        $reservation->recordOvertimePayment('pi_overtime', PaymentStatus::PROCESSING);

        // No flow in the metadata: deduced from the payment id.
        $this->event(HandlePaymentEvent::PAYMENT_FAILED, 'pi_overtime', 'requires_payment_method', flow: null);

        self::assertSame(ReservationStatus::COMPLETED, $reservation->getStatus());
        self::assertSame(PaymentStatus::REQUIRES_PAYMENT_METHOD, $reservation->getOvertimePaymentStatus());
        self::assertSame(PaymentStatus::SUCCEEDED, $reservation->getPaymentStatus());
    }

    public function testOtherEventTypesAreIgnored(): void
    {
        $reservation = $this->pendingReservation();

        self::assertTrue($this->event('charge.refunded', 'pi_initial', 'succeeded'));

        self::assertSame(ReservationStatus::PENDING, $reservation->getStatus());
        self::assertSame(0, $this->reservations->saveCount);
    }

    public function testAnUnknownPaymentIsReported(): void
    {
        self::assertFalse($this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_unknown', 'succeeded', reservationId: 999));
    }
}
