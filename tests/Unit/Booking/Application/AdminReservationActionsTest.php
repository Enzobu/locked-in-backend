<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\AdminCancelReservation\AdminCancelReservation;
use App\Booking\Application\Audit\Actor;
use App\Booking\Application\AdminCancelReservation\AdminCancelReservationCommand;
use App\Booking\Application\AdminCloseReservation\AdminCloseReservation;
use App\Booking\Application\AdminCloseReservation\AdminCloseReservationCommand;
use App\Booking\Application\CancelReservation\CancellationRefund;
use App\Booking\Application\CancelReservation\ReservationCanceller;
use App\Booking\Application\LockerStateService;
use App\Booking\Application\OvertimeCharger;
use App\Booking\Application\PendingPaymentCanceller;
use App\Booking\Application\RefundReservation\RefundReservation;
use App\Booking\Application\RefundReservation\RefundReservationCommand;
use App\Booking\Application\RemindOvertime\RemindOvertime;
use App\Booking\Application\RemindOvertime\RemindOvertimeCommand;
use App\Booking\Application\RemindOvertime\RemindOvertimeResult;
use App\Booking\Application\ReservationRefunder;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Entity\ReservationAuditEntry;
use App\Booking\Domain\Enum\AuditActorType;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\InvalidRefundAmount;
use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Booking\Domain\Exception\NoOutstandingOvertime;
use App\Booking\Domain\Exception\NothingToRefund;
use App\Booking\Domain\Exception\RefundFailed;
use App\Identity\Domain\Entity\User;
use App\Payment\Application\PaymentCustomerResolver;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Tests\Double\Booking\InMemoryReservationAuditTrail;
use App\Tests\Double\Booking\RecordingNotifications;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Double\InMemoryReservationRepository;
use App\Tests\Unit\Identity\Application\InMemoryCustomerRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Back-office actions on a reservation (#88): cancellation with a chosen
 * refund, refund, manual close, follow-up of an unpaid overtime, each
 * recorded in the audit trail.
 */
#[CoversClass(AdminCancelReservation::class)]
#[CoversClass(ReservationCanceller::class)]
#[CoversClass(RefundReservation::class)]
#[CoversClass(AdminCloseReservation::class)]
#[CoversClass(RemindOvertime::class)]
#[CoversClass(ReservationAuditEntry::class)]
final class AdminReservationActionsTest extends TestCase
{
    use BookingFixtures;

    private InMemoryReservationRepository $reservations;
    private InMemoryPaymentGateway $gateway;
    private InMemoryReservationAuditTrail $auditTrail;
    private RecordingNotifications $notifications;
    private User $operator;

    protected function setUp(): void
    {
        $this->reservations = new InMemoryReservationRepository();
        $this->gateway = new InMemoryPaymentGateway();
        $this->auditTrail = new InMemoryReservationAuditTrail();
        $this->notifications = new RecordingNotifications();
        $this->operator = (new User())->setEmail('operator@test.com')->setFirstname('Op')->setLastname('Erator');
    }

    private function canceller(): ReservationCanceller
    {
        return new ReservationCanceller(
            new PendingPaymentCanceller($this->gateway, new NullLogger()),
            new ReservationRefunder($this->gateway, new NullLogger()),
            new LockerStateService($this->reservations),
            $this->notifications->notifier,
            $this->auditTrail,
        );
    }

    private function cancel(Reservation $reservation, CancellationRefund $refund): Reservation
    {
        return (new AdminCancelReservation($this->canceller()))($reservation, new AdminCancelReservationCommand($this->operator, 'Customer called the support', $refund));
    }

    private function refund(Reservation $reservation, ?int $amountCents = null): Reservation
    {
        $useCase = new RefundReservation(new ReservationRefunder($this->gateway, new NullLogger()), $this->reservations, $this->auditTrail, $this->notifications->notifier);

        return $useCase($reservation, new RefundReservationCommand($this->operator, 'Commercial gesture', $amountCents));
    }

    private function paid(string $startsAt = '+1 day', string $endsAt = '+1 day 2 hours'): Reservation
    {
        $reservation = $this->reservation($this->customer(), $this->locker(), $startsAt, $endsAt);
        $reservation->recordPayment('pi_1', PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $reservation->confirmPayment();
        $reservation->recordPaymentMethod('pm_card');

        return $this->reservations->add($reservation);
    }

    // --- Cancellation -----------------------------------------------------

    public function testTheDefaultFollowsTheCustomerPolicy(): void
    {
        $started = $this->cancel($this->paid('-1 hour', '+1 hour'), CancellationRefund::policy());

        self::assertSame(ReservationStatus::CANCELLED, $started->getStatus());
        self::assertSame(RefundStatus::NOT_APPLICABLE, $started->getRefundStatus());
        self::assertSame([], $this->gateway->refundRequests);
    }

    public function testTheOperatorCanRefundInFullAfterTheStart(): void
    {
        $reservation = $this->cancel($this->paid('-1 hour', '+1 hour'), CancellationRefund::full());

        self::assertSame(RefundStatus::SUCCEEDED, $reservation->getRefundStatus());
        self::assertSame(2400, $reservation->getRefundAmountCents());
        self::assertSame(['reservation_cancelled'], $this->notifications->mailer->types());
    }

    public function testTheOperatorCanRefuseTheRefundBeforeTheStart(): void
    {
        $reservation = $this->cancel($this->paid(), CancellationRefund::none());

        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(RefundStatus::NOT_APPLICABLE, $reservation->getRefundStatus());
        self::assertSame([], $this->gateway->refundRequests);
    }

    public function testAPartialRefundRefundsThatAmount(): void
    {
        $reservation = $this->cancel($this->paid(), CancellationRefund::partial(1000));

        self::assertSame(1000, $reservation->getRefundAmountCents());
        self::assertSame(1400, $reservation->getRefundableAmountCents());
        self::assertSame(1000, $this->gateway->refundRequests[0]['amountCents']);
    }

    public function testAPartialRefundAboveTheAmountPaidCancelsNothing(): void
    {
        $reservation = $this->paid();

        try {
            $this->cancel($reservation, CancellationRefund::partial(5000));
            self::fail('5000 cents were never paid.');
        } catch (InvalidRefundAmount) {
            self::assertSame(ReservationStatus::CONFIRMED, $reservation->getStatus());
            self::assertSame([], $this->auditTrail->entries);
        }
    }

    public function testTheCancellationIsAuditedWithTheOperatorAndTheReason(): void
    {
        $reservation = $this->cancel($this->paid(), CancellationRefund::partial(1000));

        $entry = $this->auditTrail->last();
        self::assertSame('cancelled', $entry->getAction()->value);
        self::assertSame(AuditActorType::BACK_OFFICE, $entry->getActorType());
        self::assertSame($this->operator, $entry->getActorUser());
        self::assertSame('operator@test.com', $entry->getActorEmail());
        self::assertSame('Customer called the support', $entry->getReason());
        self::assertSame(['refundMode' => 'partial', 'refundStatus' => 'succeeded', 'refundAmountCents' => 1000, 'refundId' => $reservation->getRefundId()], $entry->getDetails());
    }

    public function testAnActiveReservationCannotBeCancelled(): void
    {
        $reservation = $this->paid('-1 hour', '+1 hour');
        $reservation->start();

        $this->expectException(InvalidReservationTransition::class);
        $this->cancel($reservation, CancellationRefund::full());
    }

    public function testACustomerCancellationAfterAPartialRefundRefundsTheRest(): void
    {
        $reservation = $this->paid();
        $this->refund($reservation, 1000);

        $this->canceller()->cancel($reservation, CancellationRefund::policy(), Actor::customer($reservation->getCustomer() ?? self::fail()), null, new \DateTimeImmutable());

        self::assertSame([1000, 1400], array_column($this->gateway->refundRequests, 'amountCents'));
        self::assertSame(2400, $reservation->getRefundAmountCents());
        self::assertSame(AuditActorType::CUSTOMER, $this->auditTrail->last()->getActorType());
    }

    // --- Refund -------------------------------------------------------------

    public function testARefundDoesNotChangeTheReservationAndTellsTheCustomer(): void
    {
        $reservation = $this->paid('-3 hours', '-1 hour');
        $reservation->complete(new \DateTimeImmutable('-1 hour'), 0, 0);

        $this->refund($reservation, 500);

        self::assertSame(ReservationStatus::COMPLETED, $reservation->getStatus());
        self::assertSame(500, $reservation->getRefundAmountCents());
        self::assertSame(['reservation_refunded'], $this->notifications->mailer->types());
        self::assertSame(['refunded'], $this->auditTrail->actions());
        self::assertSame(500, $this->auditTrail->last()->getDetails()['refundAmountCents']);
    }

    public function testARefusedRefundIsAuditedAndReported(): void
    {
        $reservation = $this->paid();
        $this->gateway->failing = true;

        try {
            $this->refund($reservation);
            self::fail('The provider refused the refund.');
        } catch (RefundFailed $e) {
            self::assertFalse($e->providerUnavailable);
        }
        self::assertSame(RefundStatus::FAILED, $reservation->getRefundStatus());
        self::assertSame(['refunded'], $this->auditTrail->actions());
        self::assertSame('failed', $this->auditTrail->last()->getDetails()['refundStatus']);
        self::assertSame([], $this->notifications->mailer->types());
    }

    public function testAnUnpaidReservationCannotBeRefunded(): void
    {
        $reservation = $this->reservations->add($this->reservation($this->customer(), $this->locker(), '+1 day', '+1 day 2 hours'));

        $this->expectException(NothingToRefund::class);
        $this->refund($reservation);
    }

    // --- Close and overtime -----------------------------------------------

    private function closer(): AdminCloseReservation
    {
        return new AdminCloseReservation(CloseReservationTest::closer($this->reservations, $this->gateway, new InMemoryCustomerRepository(), $this->notifications->notifier), $this->auditTrail);
    }

    public function testTheOperatorClosesAnActiveReservationWithItsOvertime(): void
    {
        $reservation = $this->paid('-3 hours', '-1 hour');
        $reservation->start();

        ($this->closer())($reservation, new AdminCloseReservationCommand($this->operator, 'Customer left without closing'));

        self::assertSame(ReservationStatus::COMPLETED, $reservation->getStatus());
        self::assertGreaterThan(0, $reservation->getOvertimeAmountCents());
        self::assertSame(['closed'], $this->auditTrail->actions());
        self::assertFalse($this->auditTrail->last()->getDetails()['waiveOvertime']);
    }

    public function testTheOperatorCanWaiveTheOvertime(): void
    {
        $reservation = $this->paid('-3 hours', '-1 hour');
        $reservation->start();

        ($this->closer())($reservation, new AdminCloseReservationCommand($this->operator, 'The locker did not open', true));

        self::assertSame(ReservationStatus::COMPLETED, $reservation->getStatus());
        self::assertSame(0, $reservation->getOvertimeAmountCents());
        self::assertSame(PaymentStatus::NONE, $reservation->getOvertimePaymentStatus());
        self::assertSame([], $this->gateway->callsTo('chargeOffSession'));
    }

    private function remind(Reservation $reservation): RemindOvertimeResult
    {
        $useCase = new RemindOvertime(
            new OvertimeCharger($this->gateway, new PaymentCustomerResolver($this->gateway, new InMemoryCustomerRepository()), new NullLogger()),
            $this->reservations,
            $this->notifications->notifier,
            $this->auditTrail,
        );

        return $useCase($reservation, new RemindOvertimeCommand($this->operator));
    }

    private function unpaidOvertime(PaymentStatus $status, bool $consent = true): Reservation
    {
        $reservation = $this->paid('-3 hours', '-1 hour');
        if (!$consent) {
            (new \ReflectionProperty(Reservation::class, 'offSessionConsentAt'))->setValue($reservation, null);
        }
        $reservation->start();
        $reservation->complete(new \DateTimeImmutable(), 60, 1200);
        $reservation->recordOvertimePayment(null, $status);

        return $reservation;
    }

    public function testADeclinedOvertimeIsChargedAgain(): void
    {
        $reservation = $this->unpaidOvertime(PaymentStatus::FAILED);

        $result = $this->remind($reservation);

        self::assertTrue($result->chargeRetried);
        self::assertCount(1, $this->gateway->callsTo('chargeOffSession'));
        self::assertSame(PaymentStatus::SUCCEEDED, $reservation->getOvertimePaymentStatus());
        self::assertSame(['overtime_charge_retried'], $this->auditTrail->actions());
        self::assertSame(['overtime_charged'], $this->notifications->mailer->types());
    }

    public function testWithoutConsentTheCustomerIsRemindedToPayInTheApp(): void
    {
        $reservation = $this->unpaidOvertime(PaymentStatus::REQUIRES_PAYMENT_METHOD, consent: false);

        $result = $this->remind($reservation);

        self::assertFalse($result->chargeRetried);
        self::assertSame([], $this->gateway->callsTo('chargeOffSession'));
        self::assertSame(['overtime_reminder_sent'], $this->auditTrail->actions());
        self::assertSame(['overtime_charged'], $this->notifications->mailer->types());
    }

    public function testAnAuthenticationRequiredIsOnlyReminded(): void
    {
        $result = $this->remind($this->unpaidOvertime(PaymentStatus::REQUIRES_ACTION));

        self::assertFalse($result->chargeRetried);
    }

    public function testNothingToFollowUpWithoutUnpaidOvertime(): void
    {
        $this->expectException(NoOutstandingOvertime::class);
        $this->remind($this->paid());
    }
}
