<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\CancelReservation\CancelReservation;
use App\Booking\Application\CancelReservation\CancelReservationCommand;
use App\Booking\Application\CancelReservation\ReservationCanceller;
use App\Booking\Application\ReservationRefunder;
use App\Booking\Application\LockerStateService;
use App\Booking\Application\PendingPaymentCanceller;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Booking\Domain\Exception\ReservationNotFound;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Tests\Double\Booking\InMemoryReservationAuditTrail;
use App\Tests\Double\Booking\RecordingNotifications;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Double\InMemoryReservationRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(CancelReservation::class)]
#[CoversClass(PendingPaymentCanceller::class)]
#[CoversClass(ReservationCanceller::class)]
#[CoversClass(ReservationRefunder::class)]
final class CancelReservationTest extends TestCase
{
    use BookingFixtures;

    private InMemoryReservationRepository $reservations;
    private InMemoryPaymentGateway $gateway;
    private CancelReservation $cancelReservation;
    private Customer $owner;
    private RecordingNotifications $notifications;
    private InMemoryReservationAuditTrail $auditTrail;

    protected function setUp(): void
    {
        $this->reservations = new InMemoryReservationRepository();
        $this->gateway = new InMemoryPaymentGateway();
        $this->cancelReservation = new CancelReservation(
            $this->reservations,
            new ReservationCanceller(
                new PendingPaymentCanceller($this->gateway, new NullLogger()),
                new ReservationRefunder($this->gateway, new NullLogger()),
                new LockerStateService($this->reservations),
                ($this->notifications = new RecordingNotifications())->notifier,
                $this->auditTrail = new InMemoryReservationAuditTrail(),
            ),
        );
        $this->owner = $this->customer();
    }

    private function paidReservation(string $startsAt, string $endsAt): Reservation
    {
        $reservation = $this->reservation($this->owner, $this->locker(), $startsAt, $endsAt);
        $reservation->recordPayment('pi_paid', PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $reservation->confirmPayment();
        $reservation->getLocker()?->setStatus(LockerStatus::RESERVED);

        return $this->reservations->add($reservation);
    }

    private function cancel(Reservation $reservation, ?Customer $by = null): Reservation
    {
        return ($this->cancelReservation)(new CancelReservationCommand((int) $reservation->getId(), $by ?? $this->owner));
    }

    public function testAnUnpaidReservationIsCancelledWithoutRefund(): void
    {
        $reservation = $this->reservations->add($this->reservation($this->owner, $this->locker(), '+1 day', '+1 day 2 hours'));

        $this->cancel($reservation);

        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertNotNull($reservation->getCancelledAt());
        self::assertSame(RefundStatus::NONE, $reservation->getRefundStatus());
        self::assertSame([], $this->gateway->calls);
    }

    public function testAPaidReservationCancelledBeforeItsStartIsRefundedAndFreesTheLocker(): void
    {
        $reservation = $this->paidReservation('+1 day', '+1 day 2 hours');

        $this->cancel($reservation);

        self::assertSame(['pi_paid'], $this->gateway->callsTo('refund'));
        self::assertSame(RefundStatus::SUCCEEDED, $reservation->getRefundStatus());
        self::assertSame(2400, $reservation->getRefundAmountCents());
        self::assertNotNull($reservation->getRefundId());
        self::assertSame(LockerStatus::AVAILABLE, $reservation->getLocker()?->getStatus());
        self::assertGreaterThan(0, $this->reservations->saveCount);
        // #76: cancellation email with the refund, push notification.
        self::assertSame(['reservation_cancelled'], $this->notifications->mailer->types());
        self::assertSame(['cancelled'], $this->notifications->push->types());
    }

    public function testANotificationFailureNeverFailsTheCancellation(): void
    {
        $reservation = $this->paidReservation('+1 day', '+1 day 2 hours');
        $this->notifications->mailer->fail = true;

        $this->cancel($reservation);

        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(RefundStatus::SUCCEEDED, $reservation->getRefundStatus());
        // The push notification is still sent.
        self::assertSame(['cancelled'], $this->notifications->push->types());
    }

    public function testNoRefundOnceTheSlotHasStarted(): void
    {
        $reservation = $this->paidReservation('-1 hour', '+1 hour');

        $this->cancel($reservation);

        self::assertSame(RefundStatus::NOT_APPLICABLE, $reservation->getRefundStatus());
        self::assertSame(0, $reservation->getRefundAmountCents());
        self::assertSame([], $this->gateway->callsTo('refund'));
    }

    public function testThePaymentOfAPendingReservationIsCancelled(): void
    {
        $reservation = $this->reservation($this->owner, $this->locker(), '+1 day', '+1 day 2 hours');
        $reservation->recordPayment('pi_pending', PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $this->reservations->add($reservation);

        $this->cancel($reservation);

        self::assertSame(['pi_pending'], $this->gateway->callsTo('cancelPayment'));
        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(RefundStatus::NONE, $reservation->getRefundStatus());
        self::assertSame([], $this->gateway->callsTo('refund'));
    }

    public function testAPendingReservationPaidJustBeforeTheCancellationIsRefunded(): void
    {
        $reservation = $this->reservation($this->owner, $this->locker(), '+1 day', '+1 day 2 hours');
        $reservation->recordPayment('pi_pending', PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $this->reservations->add($reservation);
        $this->gateway->uncancellableStatus = PaymentStatus::SUCCEEDED;

        $this->cancel($reservation);

        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(['pi_pending'], $this->gateway->callsTo('refund'));
        self::assertSame(RefundStatus::SUCCEEDED, $reservation->getRefundStatus());
        self::assertSame('pm_card', $reservation->getPaymentMethodId());
    }

    public function testCancellingTwiceRequestsOneRefundAtTheProvider(): void
    {
        $reservation = $this->paidReservation('+1 day', '+1 day 2 hours');
        $this->cancel($reservation);

        $this->expectException(InvalidReservationTransition::class);
        try {
            $this->cancel($reservation);
        } finally {
            self::assertCount(1, $this->gateway->callsTo('refund'));
        }
    }

    public function testAFailedRefundIsRecordedAndTheCancellationGoesThrough(): void
    {
        $reservation = $this->paidReservation('+1 day', '+1 day 2 hours');
        $this->gateway->failing = true;

        $this->cancel($reservation);

        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(RefundStatus::FAILED, $reservation->getRefundStatus());
    }

    public function testAnActiveReservationIsNeitherCancelledNorRefunded(): void
    {
        $reservation = $this->paidReservation('-1 hour', '+1 hour');
        $reservation->start();

        try {
            $this->cancel($reservation);
            self::fail('An active reservation cannot be cancelled.');
        } catch (InvalidReservationTransition) {
            self::assertSame(ReservationStatus::ACTIVE, $reservation->getStatus());
            self::assertSame([], $this->gateway->calls);
        }
    }

    public function testAnotherCustomersReservationIsNotFound(): void
    {
        $reservation = $this->paidReservation('+1 day', '+1 day 2 hours');

        $this->expectException(ReservationNotFound::class);
        $this->cancel($reservation, $this->customer());
    }
}
