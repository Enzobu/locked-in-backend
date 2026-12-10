<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\CloseReservation\CloseReservation;
use App\Booking\Application\CloseReservation\CloseReservationCommand;
use App\Booking\Application\CloseReservation\CloseReservationResult;
use App\Booking\Application\LockerStateService;
use App\Booking\Application\Notification\ReservationNotifier;
use App\Booking\Application\OvertimeCharger;
use App\Booking\Application\ReservationCloser;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Booking\Domain\Exception\ReservationAccessDenied;
use App\Booking\Domain\Exception\ReservationNotFound;
use App\Booking\Domain\Service\ReservationPricingService;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Application\PaymentCustomerResolver;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Port\PaymentIntent;
use App\Payment\Domain\Port\PaymentRequest;
use App\Tests\Double\Booking\RecordingNotifications;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Double\InMemoryReservationRepository;
use App\Tests\Unit\Identity\Application\InMemoryCustomerRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(CloseReservation::class)]
#[CoversClass(ReservationCloser::class)]
#[CoversClass(OvertimeCharger::class)]
final class CloseReservationTest extends TestCase
{
    use BookingFixtures;

    private InMemoryReservationRepository $reservations;
    private InMemoryPaymentGateway $gateway;
    private InMemoryCustomerRepository $customers;
    private CloseReservation $closeReservation;
    private Customer $owner;
    private RecordingNotifications $notifications;

    protected function setUp(): void
    {
        $this->reservations = new InMemoryReservationRepository();
        $this->gateway = new InMemoryPaymentGateway();
        $this->customers = new InMemoryCustomerRepository();
        $this->closeReservation = new CloseReservation(
            $this->reservations,
            self::closer($this->reservations, $this->gateway, $this->customers, ($this->notifications = new RecordingNotifications())->notifier),
        );
        $this->owner = $this->customer();
    }

    public static function closer(InMemoryReservationRepository $reservations, InMemoryPaymentGateway $gateway, InMemoryCustomerRepository $customers, ?ReservationNotifier $notifier = null): ReservationCloser
    {
        return new ReservationCloser(
            new ReservationPricingService(),
            new OvertimeCharger($gateway, new PaymentCustomerResolver($gateway, $customers), new NullLogger()),
            new LockerStateService($reservations),
            $notifier ?? (new RecordingNotifications())->notifier,
        );
    }

    /**
     * A paid reservation opened by the customer, 1200 cents per hour.
     */
    private function activeReservation(string $endsAt): Reservation
    {
        $reservation = $this->reservation($this->owner, $this->locker(1200), '-3 hours', $endsAt);
        $reservation->recordPayment('pi_initial', PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $reservation->confirmPayment();
        $reservation->recordPaymentMethod('pm_card');
        $reservation->start();
        $reservation->getLocker()?->setStatus(LockerStatus::OCCUPIED);

        return $this->reservations->add($reservation);
    }

    private function close(Reservation $reservation, ?Customer $by = null): CloseReservationResult
    {
        return ($this->closeReservation)(new CloseReservationCommand((int) $reservation->getId(), $by ?? $this->owner));
    }

    public function testClosingOnTimeChargesNothingAndFreesTheLocker(): void
    {
        $reservation = $this->activeReservation('-3 minutes');

        $result = $this->close($reservation);

        self::assertFalse($result->alreadyClosed);
        self::assertSame(ReservationStatus::COMPLETED, $reservation->getStatus());
        self::assertSame(0, $reservation->getOvertimeAmountCents());
        self::assertSame(PaymentStatus::NONE, $reservation->getOvertimePaymentStatus());
        self::assertSame([], $this->gateway->calls);
        self::assertSame(LockerStatus::AVAILABLE, $reservation->getLocker()?->getStatus());
        self::assertSame([], $this->notifications->mailer->types());
    }

    /**
     * #83: Stripe cannot charge less than 0.50 EUR; a smaller overtime is waived.
     */
    public function testAnOvertimeUnderTheMinimumChargeIsWaived(): void
    {
        $reservation = $this->reservation($this->owner, $this->locker(100), '-3 hours', '-20 minutes');
        $reservation->recordPayment('pi_initial', PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $reservation->confirmPayment();
        $reservation->start();
        $this->reservations->add($reservation);

        $this->close($reservation);

        self::assertSame(ReservationStatus::COMPLETED, $reservation->getStatus());
        self::assertGreaterThan(0, $reservation->getOvertimeMinutes());
        self::assertSame(0, $reservation->getOvertimeAmountCents());
        self::assertSame(PaymentStatus::NONE, $reservation->getOvertimePaymentStatus());
        self::assertSame([], $this->gateway->callsTo('chargeOffSession'));
    }

    /**
     * #92: without the customer's consent the saved card is not charged; the
     * overtime is due, paid in the app.
     */
    public function testWithoutConsentTheOvertimeIsNotChargedOffSession(): void
    {
        $reservation = (new Reservation())
            ->setCustomer($this->owner)
            ->setLocker($this->locker(1200))
            ->setStartsAt(new \DateTimeImmutable('-3 hours'))
            ->setEndsAt(new \DateTimeImmutable('-40 minutes'))
            ->setPlannedAmountCents(2400);
        $reservation->recordPayment('pi_initial', PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $reservation->confirmPayment();
        $reservation->start();
        $this->reservations->add($reservation);

        $this->close($reservation);

        self::assertSame(900, $reservation->getOvertimeAmountCents());
        self::assertSame([], $this->gateway->callsTo('chargeOffSession'));
        self::assertSame(PaymentStatus::REQUIRES_PAYMENT_METHOD, $reservation->getOvertimePaymentStatus());
        self::assertTrue($reservation->hasOutstandingOvertime());
    }

    public function testTheReservationEndsAtTheServerTime(): void
    {
        $reservation = $this->activeReservation('-1 hour');
        $before = new \DateTimeImmutable();

        $this->close($reservation);

        self::assertGreaterThanOrEqual($before, $reservation->getActualEndsAt());
        self::assertLessThanOrEqual(new \DateTimeImmutable(), $reservation->getActualEndsAt());
    }

    public function testOvertimeIsChargedOffSessionOnTheCardOfTheInitialPayment(): void
    {
        // About 40 minutes late: 35 billable minutes = 3 steps of 15 minutes at 300 cents.
        $reservation = $this->activeReservation('-40 minutes');

        $this->close($reservation);

        self::assertSame(900, $reservation->getOvertimeAmountCents());
        self::assertSame(PaymentStatus::SUCCEEDED, $reservation->getOvertimePaymentStatus());
        self::assertNotNull($reservation->getOvertimePaymentIntentId());
        self::assertFalse($reservation->hasOutstandingOvertime());

        /** @var PaymentRequest $charge */
        [$charge] = $this->gateway->callsTo('chargeOffSession');
        self::assertSame(900, $charge->amountCents);
        self::assertSame('eur', $charge->currency);
        self::assertSame('cus_1', $charge->customerId);
        self::assertSame('pm_card', $charge->paymentMethodId);
        self::assertSame('overtime-'.$reservation->getId(), $charge->idempotencyKey);
        self::assertSame('overtime', $charge->metadata['flow']);
        self::assertSame((string) $reservation->getId(), $charge->metadata['reservation_id']);
        // The provider customer is created once and stored on the customer.
        self::assertSame('cus_1', $this->owner->getStripeCustomerId());
        self::assertSame(1, $this->customers->saveCount);
        // #90: the overtime is told by email, once the charge is known.
        self::assertSame(['overtime_charged'], $this->notifications->mailer->types());
    }

    public function testThePaymentMethodIsReadFromTheProviderWhenItWasNotRecorded(): void
    {
        $reservation = $this->reservation($this->owner, $this->locker(1200), '-3 hours', '-40 minutes');
        $reservation->recordPayment('pi_initial', PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $reservation->confirmPayment();
        $reservation->start();
        $this->reservations->add($reservation);
        $this->gateway->payments['pi_initial'] = new PaymentIntent('pi_initial', PaymentStatus::SUCCEEDED, null, 'pm_from_stripe');

        $this->close($reservation);

        /** @var PaymentRequest $charge */
        [$charge] = $this->gateway->callsTo('chargeOffSession');
        self::assertSame('pm_from_stripe', $charge->paymentMethodId);
        self::assertSame('pm_from_stripe', $reservation->getPaymentMethodId());
    }

    public function testClosingTwiceNeverChargesTwice(): void
    {
        $reservation = $this->activeReservation('-40 minutes');

        $this->close($reservation);
        $second = $this->close($reservation);

        self::assertTrue($second->alreadyClosed);
        self::assertCount(1, $this->gateway->callsTo('chargeOffSession'));
        self::assertSame(1, $reservation->getOvertimeChargeAttempts());
    }

    public function testAConfirmedReservationNeverOpenedIsClosedWithoutOvertime(): void
    {
        $reservation = $this->reservation($this->owner, $this->locker(1200), '-3 hours', '-1 hour');
        $reservation->recordPayment('pi_initial', PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $reservation->confirmPayment();
        $this->reservations->add($reservation);

        $this->close($reservation);

        self::assertSame(ReservationStatus::COMPLETED, $reservation->getStatus());
        self::assertEquals($reservation->getEndsAt(), $reservation->getActualEndsAt());
        self::assertSame(0, $reservation->getOvertimeAmountCents());
        self::assertSame([], $this->gateway->calls);
    }

    public function testADeclinedChargeCompletesTheReservationAndLeavesTheOvertimeOutstanding(): void
    {
        $reservation = $this->activeReservation('-40 minutes');
        $this->gateway->failing = true;

        $this->close($reservation);

        self::assertSame(ReservationStatus::COMPLETED, $reservation->getStatus());
        self::assertSame(PaymentStatus::FAILED, $reservation->getOvertimePaymentStatus());
        self::assertNull($reservation->getOvertimePaymentIntentId());
        self::assertTrue($reservation->hasOutstandingOvertime());
        self::assertSame(LockerStatus::AVAILABLE, $reservation->getLocker()?->getStatus());
    }

    public function testAChargeThatNeedsAuthenticationLeavesTheOvertimeOutstanding(): void
    {
        $reservation = $this->activeReservation('-40 minutes');
        $this->gateway->offSessionStatus = PaymentStatus::REQUIRES_ACTION;

        $this->close($reservation);

        self::assertSame(PaymentStatus::REQUIRES_ACTION, $reservation->getOvertimePaymentStatus());
        self::assertTrue($reservation->hasOutstandingOvertime());
    }

    public function testACancelledReservationCannotBeClosed(): void
    {
        $reservation = $this->reservations->add($this->reservation($this->owner, $this->locker(), '+1 day', '+1 day 2 hours'));
        $reservation->cancel(new \DateTimeImmutable());

        $this->expectException(InvalidReservationTransition::class);
        $this->close($reservation);
    }

    public function testAnotherCustomerCannotCloseTheReservation(): void
    {
        $reservation = $this->activeReservation('+1 hour');

        $this->expectException(ReservationAccessDenied::class);
        $this->close($reservation, $this->customer());
    }

    public function testAnUnknownReservationIsNotFound(): void
    {
        $this->expectException(ReservationNotFound::class);
        ($this->closeReservation)(new CloseReservationCommand(404, $this->owner));
    }
}
