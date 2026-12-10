<?php

namespace App\Tests\Unit\Payment\Application;

use App\Payment\Application\HandleDisputeEvent\HandleDisputeEvent;
use App\Payment\Application\HandleDisputeEvent\HandleDisputeEventCommand;
use App\Payment\Domain\Enum\DisputeStatus;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryReservationRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(HandleDisputeEvent::class)]
final class HandleDisputeEventTest extends TestCase
{
    use BookingFixtures;

    private InMemoryReservationRepository $reservations;
    private HandleDisputeEvent $handle;

    protected function setUp(): void
    {
        $this->reservations = new InMemoryReservationRepository();
        $this->handle = new HandleDisputeEvent($this->reservations, new NullLogger());
    }

    public function testADisputeOnTheInitialPaymentIsRecordedThenUpdated(): void
    {
        $reservation = $this->reservation($this->customer(), $this->locker(), '-1 day', '-23 hours');
        $reservation->recordPayment('pi_initial', PaymentStatus::SUCCEEDED);
        $this->reservations->add($reservation);

        self::assertTrue(($this->handle)(new HandleDisputeEventCommand('charge.dispute.created', 'pi_initial', 'needs_response', 'dp_1', 2400)));
        self::assertSame(DisputeStatus::NEEDS_RESPONSE, $reservation->getDisputeStatus());
        self::assertSame('dp_1', $reservation->getDisputeId());

        ($this->handle)(new HandleDisputeEventCommand('charge.dispute.closed', 'pi_initial', 'lost'));
        self::assertSame(DisputeStatus::LOST, $reservation->getDisputeStatus());
        self::assertSame('dp_1', $reservation->getDisputeId());
    }

    public function testADisputeOnTheOvertimePaymentIsRecorded(): void
    {
        $reservation = $this->reservation($this->customer(), $this->locker(), '-1 day', '-23 hours');
        $reservation->recordPayment('pi_initial', PaymentStatus::SUCCEEDED);
        $reservation->confirmPayment();
        $reservation->complete(new \DateTimeImmutable(), 40, 900);
        $reservation->recordOvertimePayment('pi_overtime', PaymentStatus::SUCCEEDED);
        $this->reservations->add($reservation);

        ($this->handle)(new HandleDisputeEventCommand('charge.dispute.created', 'pi_overtime', 'warning_needs_response', 'dp_2'));

        self::assertSame(DisputeStatus::WARNING_NEEDS_RESPONSE, $reservation->getDisputeStatus());
    }

    public function testAnUnknownStatusIsRecordedAsUnknown(): void
    {
        $reservation = $this->reservation($this->customer(), $this->locker(), '-1 day', '-23 hours');
        $reservation->recordPayment('pi_initial', PaymentStatus::SUCCEEDED);
        $this->reservations->add($reservation);

        ($this->handle)(new HandleDisputeEventCommand('charge.dispute.updated', 'pi_initial', 'brand_new_status', 'dp_1'));

        self::assertSame(DisputeStatus::UNKNOWN, $reservation->getDisputeStatus());
    }

    public function testADisputeOfAnUnknownPaymentIsReported(): void
    {
        self::assertFalse(($this->handle)(new HandleDisputeEventCommand('charge.dispute.created', 'pi_unknown', 'needs_response')));
    }
}
