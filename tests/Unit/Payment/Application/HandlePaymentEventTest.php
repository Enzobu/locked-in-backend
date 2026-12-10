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
use App\Tests\Double\Booking\RecordingNotifications;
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
    private RecordingNotifications $notifications;

    protected function setUp(): void
    {
        $this->reservations = new InMemoryReservationRepository();
        $this->gateway = new InMemoryPaymentGateway();
        $this->notifications = new RecordingNotifications();
        $this->handle = new HandlePaymentEvent($this->reservations, new LockerStateService($this->reservations), $this->gateway, $this->notifications->notifier, new NullLogger());
    }

    private function pendingReservation(string $startsAt = '+1 day', string $endsAt = '+1 day 2 hours'): Reservation
    {
        $reservation = $this->reservation($this->customer(), $this->locker(), $startsAt, $endsAt);
        $reservation->recordPayment('pi_initial', PaymentStatus::REQUIRES_PAYMENT_METHOD);

        return $this->reservations->add($reservation);
    }

    private function event(string $type, string $paymentId, ?string $status, ?string $flow = 'initial', ?int $reservationId = null, ?string $paymentMethodId = null, ?int $amountCents = null, ?string $currency = null): bool
    {
        return ($this->handle)(new HandlePaymentEventCommand($type, $paymentId, $status, $flow, $reservationId, $paymentMethodId, $amountCents, $currency));
    }

    public function testASucceededPaymentConfirmsTheReservationAndReservesTheLocker(): void
    {
        $reservation = $this->pendingReservation();

        self::assertTrue($this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded', reservationId: $reservation->getId()));

        self::assertSame(ReservationStatus::CONFIRMED, $reservation->getStatus());
        self::assertSame(PaymentStatus::SUCCEEDED, $reservation->getPaymentStatus());
        self::assertSame(LockerStatus::RESERVED, $reservation->getLocker()?->getStatus());
        // #90, #93: confirmation email with the receipt, push notification.
        self::assertSame(['reservation_confirmed'], $this->notifications->mailer->types());
        self::assertSame(['confirmed'], $this->notifications->push->types());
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
        // The confirmation is sent once.
        self::assertSame(['reservation_confirmed'], $this->notifications->mailer->types());
        self::assertSame(['confirmed'], $this->notifications->push->types());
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
        self::assertSame([], $this->notifications->mailer->types());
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
        // The customer is told once, and never told the reservation is confirmed.
        self::assertSame(['late_payment_refunded'], $this->notifications->mailer->types());
        self::assertSame([], $this->notifications->push->types());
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

    /**
     * #97: without a known flow in the metadata, the reservation's initial
     * payment is the booking.
     */
    public function testAnUnknownFlowIsDeducedFromThePayment(): void
    {
        $reservation = $this->pendingReservation();

        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded', flow: 'unknown', reservationId: $reservation->getId());

        self::assertSame(ReservationStatus::CONFIRMED, $reservation->getStatus());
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

    /**
     * #82: a declined card can be retried on the same payment, the slot stays held.
     */
    public function testAFailedPaymentAttemptKeepsTheSlotHeld(): void
    {
        $reservation = $this->pendingReservation();

        $this->event(HandlePaymentEvent::PAYMENT_FAILED, 'pi_initial', 'requires_payment_method');

        self::assertSame(ReservationStatus::PENDING, $reservation->getStatus());
        self::assertSame(PaymentStatus::REQUIRES_PAYMENT_METHOD, $reservation->getPaymentStatus());

        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded', amountCents: 2400, currency: 'eur');
        self::assertSame(ReservationStatus::CONFIRMED, $reservation->getStatus());
    }

    public function testALateFailedAttemptDoesNotUndoASucceededPayment(): void
    {
        $reservation = $this->pendingReservation();
        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded');

        // Stripe does not guarantee the order of events.
        $this->event(HandlePaymentEvent::PAYMENT_FAILED, 'pi_initial', 'requires_payment_method');

        self::assertSame(ReservationStatus::CONFIRMED, $reservation->getStatus());
        self::assertSame(PaymentStatus::SUCCEEDED, $reservation->getPaymentStatus());
    }

    public function testACancelledPaymentCancelsTheReservationAndFreesTheLocker(): void
    {
        $reservation = $this->pendingReservation();
        $reservation->getLocker()?->setStatus(LockerStatus::RESERVED);

        $this->event(HandlePaymentEvent::PAYMENT_CANCELED, 'pi_initial', 'canceled');

        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(PaymentStatus::CANCELED, $reservation->getPaymentStatus());
        self::assertSame(LockerStatus::AVAILABLE, $reservation->getLocker()?->getStatus());
    }

    public function testASuccessWithTheExpectedAmountConfirms(): void
    {
        $reservation = $this->pendingReservation();

        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded', amountCents: 2400, currency: 'EUR');

        self::assertSame(ReservationStatus::CONFIRMED, $reservation->getStatus());
    }

    public function testASuccessWithAnotherAmountIsRefundedAndDoesNotConfirm(): void
    {
        $reservation = $this->pendingReservation();

        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded', amountCents: 100, currency: 'eur');

        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(['pi_initial'], $this->gateway->callsTo('refund'));
        self::assertSame(RefundStatus::SUCCEEDED, $reservation->getRefundStatus());
        self::assertSame(LockerStatus::AVAILABLE, $reservation->getLocker()?->getStatus());
    }

    public function testASuccessInAnotherCurrencyDoesNotConfirm(): void
    {
        $reservation = $this->pendingReservation();

        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_initial', 'succeeded', amountCents: 2400, currency: 'usd');

        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(['pi_initial'], $this->gateway->callsTo('refund'));
    }

    public function testAnOvertimeSuccessWithAnotherAmountIsNotMarkedPaid(): void
    {
        $reservation = $this->pendingReservation();
        $reservation->confirmPayment();
        $reservation->complete(new \DateTimeImmutable(), 40, 900);
        $reservation->recordOvertimePayment('pi_overtime', PaymentStatus::REQUIRES_ACTION);

        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_overtime', 'succeeded', flow: 'overtime', amountCents: 50, currency: 'eur');

        self::assertSame(PaymentStatus::REQUIRES_ACTION, $reservation->getOvertimePaymentStatus());
        self::assertTrue($reservation->hasOutstandingOvertime());

        $this->event(HandlePaymentEvent::PAYMENT_SUCCEEDED, 'pi_overtime', 'succeeded', flow: 'overtime', amountCents: 900, currency: 'eur');
        self::assertFalse($reservation->hasOutstandingOvertime());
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
