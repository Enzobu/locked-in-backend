<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\CancelReservation\CancelReservation;
use App\Booking\Application\CancelReservation\CancelReservationCommand;
use App\Booking\Application\LockerStateService;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Booking\Domain\Exception\ReservationNotFound;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Double\InMemoryReservationRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(CancelReservation::class)]
final class CancelReservationTest extends TestCase
{
    use BookingFixtures;

    private InMemoryReservationRepository $reservations;
    private InMemoryPaymentGateway $gateway;
    private CancelReservation $cancelReservation;
    private Customer $owner;

    protected function setUp(): void
    {
        $this->reservations = new InMemoryReservationRepository();
        $this->gateway = new InMemoryPaymentGateway();
        $this->cancelReservation = new CancelReservation(
            $this->reservations,
            $this->gateway,
            new LockerStateService($this->reservations),
            new NullLogger(),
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
        self::assertNotNull($reservation->getRefundId());
        self::assertSame(LockerStatus::AVAILABLE, $reservation->getLocker()?->getStatus());
        self::assertGreaterThan(0, $this->reservations->saveCount);
    }

    public function testNoRefundOnceTheSlotHasStarted(): void
    {
        $reservation = $this->paidReservation('-1 hour', '+1 hour');

        $this->cancel($reservation);

        self::assertSame(RefundStatus::NOT_APPLICABLE, $reservation->getRefundStatus());
        self::assertSame([], $this->gateway->callsTo('refund'));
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
