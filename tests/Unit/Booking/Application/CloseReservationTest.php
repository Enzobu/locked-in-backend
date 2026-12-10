<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\CloseReservation\CloseReservation;
use App\Booking\Application\CloseReservation\CloseReservationCommand;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Booking\Domain\Exception\ReservationAccessDenied;
use App\Booking\Domain\Exception\ReservationNotFound;
use App\Booking\Domain\Service\ReservationPricingService;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Application\PaymentCustomerResolver;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Port\PaymentRequest;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Double\InMemoryReservationRepository;
use App\Tests\Unit\Identity\Application\InMemoryCustomerRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(CloseReservation::class)]
final class CloseReservationTest extends TestCase
{
    use BookingFixtures;

    private InMemoryReservationRepository $reservations;
    private InMemoryPaymentGateway $gateway;
    private InMemoryCustomerRepository $customers;
    private CloseReservation $closeReservation;
    private Customer $owner;

    protected function setUp(): void
    {
        $this->reservations = new InMemoryReservationRepository();
        $this->gateway = new InMemoryPaymentGateway();
        $this->customers = new InMemoryCustomerRepository();
        $this->closeReservation = new CloseReservation(
            $this->reservations,
            new ReservationPricingService(),
            $this->gateway,
            new PaymentCustomerResolver($this->gateway, $this->customers),
            new NullLogger(),
        );
        $this->owner = $this->customer();
    }

    /**
     * A paid reservation ending at 12:00, 1200 cents per hour.
     */
    private function activeReservation(): Reservation
    {
        $reservation = $this->reservation($this->owner, $this->locker(1200), '2030-01-01 10:00', '2030-01-01 12:00');
        $reservation->confirmPayment();
        $reservation->start();

        return $this->reservations->add($reservation);
    }

    private function close(Reservation $reservation, string $endedAt, ?Customer $by = null): \App\Booking\Application\CloseReservation\CloseReservationResult
    {
        return ($this->closeReservation)(new CloseReservationCommand((int) $reservation->getId(), $by ?? $this->owner, new \DateTimeImmutable($endedAt)));
    }

    public function testClosingOnTimeChargesNothing(): void
    {
        $reservation = $this->activeReservation();

        $result = $this->close($reservation, '2030-01-01 12:03');

        self::assertFalse($result->overtimeChargeFailed);
        self::assertSame(ReservationStatus::COMPLETED, $reservation->getStatus());
        self::assertSame(3, $reservation->getOvertimeMinutes());
        self::assertSame(0, $reservation->getOvertimeAmountCents());
        self::assertSame(PaymentStatus::NONE, $reservation->getOvertimePaymentStatus());
        self::assertSame([], $this->gateway->calls);
        self::assertSame(1, $this->reservations->saveCount);
    }

    public function testOvertimeIsChargedOffSession(): void
    {
        $reservation = $this->activeReservation();

        // 40 minutes late: 35 billable minutes = 3 steps of 15 minutes at 300 cents.
        $result = $this->close($reservation, '2030-01-01 12:40');

        self::assertFalse($result->overtimeChargeFailed);
        self::assertSame(900, $reservation->getOvertimeAmountCents());
        self::assertSame(PaymentStatus::SUCCEEDED, $reservation->getOvertimePaymentStatus());
        self::assertNotNull($reservation->getOvertimePaymentIntentId());

        /** @var PaymentRequest $charge */
        [$charge] = $this->gateway->callsTo('chargeOffSession');
        self::assertSame(900, $charge->amountCents);
        self::assertSame('eur', $charge->currency);
        self::assertSame('cus_1', $charge->customerId);
        self::assertSame('overtime', $charge->metadata['flow']);
        self::assertSame((string) $reservation->getId(), $charge->metadata['reservation_id']);
        // The provider customer is created once and stored on the customer.
        self::assertSame('cus_1', $this->owner->getStripeCustomerId());
        self::assertSame(1, $this->customers->saveCount);
    }

    public function testAFailedChargeStillCompletesTheReservation(): void
    {
        $reservation = $this->activeReservation();
        $this->gateway->failing = true;

        $result = $this->close($reservation, '2030-01-01 12:40');

        self::assertTrue($result->overtimeChargeFailed);
        self::assertSame(ReservationStatus::COMPLETED, $reservation->getStatus());
        self::assertSame(PaymentStatus::FAILED, $reservation->getOvertimePaymentStatus());
        self::assertNull($reservation->getOvertimePaymentIntentId());
    }

    public function testACancelledReservationCannotBeClosed(): void
    {
        $reservation = $this->reservations->add($this->reservation($this->owner, $this->locker(), '2030-01-01 10:00', '2030-01-01 12:00'));
        $reservation->cancel(new \DateTimeImmutable());

        $this->expectException(InvalidReservationTransition::class);
        $this->close($reservation, '2030-01-01 13:00');
    }

    public function testAnotherCustomerCannotCloseTheReservation(): void
    {
        $reservation = $this->activeReservation();

        $this->expectException(ReservationAccessDenied::class);
        $this->close($reservation, '2030-01-01 12:00', $this->customer());
    }

    public function testAnUnknownReservationIsNotFound(): void
    {
        $this->expectException(ReservationNotFound::class);
        ($this->closeReservation)(new CloseReservationCommand(404, $this->owner));
    }
}
