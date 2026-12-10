<?php

namespace App\Tests\Unit\Payment\Application;

use App\Payment\Application\HandleRefundEvent\HandleRefundEvent;
use App\Payment\Application\HandleRefundEvent\HandleRefundEventCommand;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryReservationRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HandleRefundEvent::class)]
final class HandleRefundEventTest extends TestCase
{
    use BookingFixtures;

    public function testTheRefundStatusReportedByTheProviderIsRecorded(): void
    {
        $reservations = new InMemoryReservationRepository();
        $reservation = $this->reservation($this->customer(), $this->locker(), '+1 day', '+1 day 2 hours');
        $reservation->recordPayment('pi_paid', PaymentStatus::SUCCEEDED);
        $reservation->confirmPayment();
        $reservation->cancel(new \DateTimeImmutable());
        $reservation->recordRefund(RefundStatus::PENDING, 're_1', 2400);
        $reservations->add($reservation);

        $handle = new HandleRefundEvent($reservations);
        self::assertTrue($handle(new HandleRefundEventCommand('pi_paid', 'succeeded', 're_1', 2400)));
        self::assertSame(RefundStatus::SUCCEEDED, $reservation->getRefundStatus());

        self::assertTrue($handle(new HandleRefundEventCommand('pi_paid', 'failed', null, null)));
        self::assertSame(RefundStatus::FAILED, $reservation->getRefundStatus());
        self::assertSame('re_1', $reservation->getRefundId());
        self::assertSame(2400, $reservation->getRefundAmountCents());
    }

    public function testARefundMadeFromTheDashboardIsRecorded(): void
    {
        $reservations = new InMemoryReservationRepository();
        $reservation = $this->reservation($this->customer(), $this->locker(), '+1 day', '+1 day 2 hours');
        $reservation->recordPayment('pi_paid', PaymentStatus::SUCCEEDED);
        $reservation->confirmPayment();
        $reservations->add($reservation);

        (new HandleRefundEvent($reservations))(new HandleRefundEventCommand('pi_paid', 'succeeded', 're_dashboard', 1000));

        self::assertSame(RefundStatus::SUCCEEDED, $reservation->getRefundStatus());
        self::assertSame(1000, $reservation->getRefundAmountCents());
    }

    public function testARefundOfAnotherPaymentIsNotRecorded(): void
    {
        $reservations = new InMemoryReservationRepository();
        $reservation = $this->reservation($this->customer(), $this->locker(), '+1 day', '+1 day 2 hours');
        $reservation->recordPayment('pi_paid', PaymentStatus::SUCCEEDED);
        $reservation->confirmPayment();
        $reservation->start();
        $reservation->complete(new \DateTimeImmutable(), 40, 900);
        $reservation->recordOvertimePayment('pi_overtime', PaymentStatus::SUCCEEDED);
        $reservations->add($reservation);

        $handle = new HandleRefundEvent($reservations);
        self::assertFalse($handle(new HandleRefundEventCommand('pi_overtime', 'succeeded', 're_2', 900)));
        self::assertFalse($handle(new HandleRefundEventCommand('pi_unknown', 'succeeded')));
        self::assertSame(RefundStatus::NONE, $reservation->getRefundStatus());
    }
}
