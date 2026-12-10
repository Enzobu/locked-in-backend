<?php

namespace App\Tests\Unit\Booking\Domain;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Payment\Domain\Enum\PaymentStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Reservation::class)]
final class ReservationTransitionsTest extends TestCase
{
    public function testANewReservationIsPendingAndUnpaid(): void
    {
        $reservation = new Reservation();

        self::assertSame(ReservationStatus::PENDING, $reservation->getStatus());
        self::assertSame(PaymentStatus::UNPAID, $reservation->getPaymentStatus());
        self::assertSame(PaymentStatus::NONE, $reservation->getOvertimePaymentStatus());
        self::assertFalse($reservation->isPaid());
    }

    public function testConfirmPaymentConfirmsAPendingReservation(): void
    {
        $reservation = new Reservation();

        self::assertTrue($reservation->confirmPayment());
        self::assertSame(ReservationStatus::CONFIRMED, $reservation->getStatus());
        self::assertSame(PaymentStatus::SUCCEEDED, $reservation->getPaymentStatus());
    }

    public function testConfirmPaymentNeverResurrectsACancelledReservation(): void
    {
        $reservation = new Reservation();
        $reservation->cancel(new \DateTimeImmutable());

        self::assertFalse($reservation->confirmPayment());
        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(PaymentStatus::UNPAID, $reservation->getPaymentStatus());
    }

    public function testALatePaymentEventDoesNotReopenACompletedReservation(): void
    {
        $reservation = new Reservation();
        $reservation->confirmPayment();
        $reservation->complete(new \DateTimeImmutable(), 0, 0);

        $reservation->confirmPayment();

        self::assertSame(ReservationStatus::COMPLETED, $reservation->getStatus());
    }

    public function testCancelRecordsTheDate(): void
    {
        $now = new \DateTimeImmutable('2030-01-01 10:00');
        $reservation = new Reservation();
        $reservation->confirmPayment();

        $reservation->cancel($now);

        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame($now, $reservation->getCancelledAt());
    }

    public function testAnActiveReservationCannotBeCancelled(): void
    {
        $reservation = new Reservation();
        $reservation->confirmPayment();
        $reservation->start();

        $this->expectException(InvalidReservationTransition::class);
        $this->expectExceptionMessage('Reservation cannot be cancelled from status "active".');
        $reservation->cancel(new \DateTimeImmutable());
    }

    public function testOnlyAPendingReservationExpires(): void
    {
        $pending = new Reservation();
        $confirmed = new Reservation();
        $confirmed->confirmPayment();

        self::assertTrue($pending->expire());
        self::assertSame(ReservationStatus::EXPIRED, $pending->getStatus());
        self::assertFalse($confirmed->expire());
        self::assertSame(ReservationStatus::CONFIRMED, $confirmed->getStatus());
    }

    public function testFailPaymentCancelsAnUnstartedReservation(): void
    {
        $reservation = new Reservation();

        $reservation->failPayment(PaymentStatus::REQUIRES_PAYMENT_METHOD, new \DateTimeImmutable());

        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(PaymentStatus::REQUIRES_PAYMENT_METHOD, $reservation->getPaymentStatus());
        self::assertNotNull($reservation->getCancelledAt());
    }

    public function testCompleteRecordsTheOvertimeToCharge(): void
    {
        $reservation = new Reservation();
        $reservation->confirmPayment();

        $reservation->complete(new \DateTimeImmutable(), 40, 600);

        self::assertSame(ReservationStatus::COMPLETED, $reservation->getStatus());
        self::assertSame(40, $reservation->getOvertimeMinutes());
        self::assertSame(600, $reservation->getOvertimeAmountCents());
        self::assertSame(PaymentStatus::PENDING, $reservation->getOvertimePaymentStatus());
    }

    /**
     * #75: an unpaid, cancelled or already closed reservation cannot be closed.
     */
    public function testAnUnpaidReservationCannotBeClosed(): void
    {
        $this->expectException(InvalidReservationTransition::class);
        (new Reservation())->complete(new \DateTimeImmutable(), 0, 0);
    }

    public function testAClosedReservationCannotBeClosedAgain(): void
    {
        $reservation = new Reservation();
        $reservation->confirmPayment();
        $reservation->complete(new \DateTimeImmutable(), 0, 0);

        $this->expectException(InvalidReservationTransition::class);
        $reservation->complete(new \DateTimeImmutable(), 30, 300);
    }

    public function testOnlyAConfirmedReservationStarts(): void
    {
        $this->expectException(InvalidReservationTransition::class);
        (new Reservation())->start();
    }
}
