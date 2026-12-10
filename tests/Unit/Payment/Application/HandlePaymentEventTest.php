<?php

namespace App\Tests\Unit\Payment\Application;

use App\Booking\Application\LockerStateService;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Payment\Application\HandlePaymentEvent\HandlePaymentEvent;
use App\Payment\Application\HandlePaymentEvent\HandlePaymentEventCommand;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Double\InMemoryReservationRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(HandlePaymentEvent::class)]
final class HandlePaymentEventTest extends TestCase
{
    use BookingFixtures;

    private InMemoryReservationRepository $reservations;
    private InMemoryPaymentGateway $gateway;
    private HandlePaymentEvent $handle;

    protected function setUp(): void
    {
        $this->reservations = new InMemoryReservationRepository();
        $this->gateway = new InMemoryPaymentGateway();
        $this->handle = new HandlePaymentEvent($this->reservations, new LockerStateService($this->reservations), $this->gateway, new NullLogger());
    }

    private function pendingReservation(string $startsAt = '+1 day', string $endsAt = '+1 day 2 hours'): Reservation
    {
        $reservation = $this->reservation($this->customer(), $this->locker(), $startsAt, $endsAt);
        $reservation->recordPayment('pi_initial', PaymentStatus::REQUIRES_PAYMENT_METHOD);

        return $this->reservations->add($reservation);
    }

    private function event(string $type, string $paymentId, ?string $status, ?string $flow = 'initial', ?int $reservationId = null, ?string $paymentMethodId = null): bool
    {
        return ($this->handle)(new HandlePaymentEventCommand($type, $paymentId, $status, $flow, $reservationId, $paymentMethodId));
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

    public function testASuccessNeverResurrectsAnExpiredReservationAndIsRefunded(): void
    {
        $reservation = $this->pendingReservation();
        $reservation->expire();

        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded');

        self::assertSame(ReservationStatus::EXPIRED, $reservation->getStatus());
        self::assertSame(['pi_initial'], $this->gateway->callsTo('refund'));
        self::assertSame(RefundStatus::SUCCEEDED, $reservation->getRefundStatus());
        self::assertSame(PaymentStatus::SUCCEEDED, $reservation->getPaymentStatus());
    }

    public function testAPaymentMadeAfterTheCancellationIsRefundedOnce(): void
    {
        $reservation = $this->pendingReservation();
        $reservation->cancel(new \DateTimeImmutable());

        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded');
        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded');

        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(['pi_initial'], $this->gateway->callsTo('refund'));
        self::assertSame(2400, $reservation->getRefundAmountCents());
    }

    public function testAPaidReservationCancelledWithoutRefundIsNotRefundedOnReplay(): void
    {
        $reservation = $this->pendingReservation('-1 hour', '+1 hour');
        $reservation->confirmPayment();
        $reservation->cancel(new \DateTimeImmutable());
        $reservation->recordRefund(RefundStatus::NOT_APPLICABLE);

        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded');

        self::assertSame([], $this->gateway->callsTo('refund'));
        self::assertSame(RefundStatus::NOT_APPLICABLE, $reservation->getRefundStatus());
    }

    public function testThePaymentMethodIsRecordedForTheOvertime(): void
    {
        $reservation = $this->pendingReservation();

        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded', paymentMethodId: 'pm_card');

        self::assertSame('pm_card', $reservation->getPaymentMethodId());
    }

    public function testAnEventOfAnOlderOvertimePaymentIsIgnored(): void
    {
        $reservation = $this->pendingReservation();
        $reservation->confirmPayment();
        $reservation->start();
        $reservation->complete(new \DateTimeImmutable(), 40, 900);
        $reservation->recordOvertimePayment('pi_overtime_2', PaymentStatus::REQUIRES_PAYMENT_METHOD);

        $this->event(HandlePaymentEvent::PAYMENT_FAILED, 'pi_overtime_1', 'requires_payment_method', flow: 'overtime', reservationId: $reservation->getId());
        self::assertSame(PaymentStatus::REQUIRES_PAYMENT_METHOD, $reservation->getOvertimePaymentStatus());

        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_overtime_2', 'succeeded', flow: 'overtime', reservationId: $reservation->getId());
        self::assertSame(PaymentStatus::SUCCEEDED, $reservation->getOvertimePaymentStatus());
        self::assertFalse($reservation->hasOutstandingOvertime());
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
