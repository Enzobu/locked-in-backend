<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\OvertimeCharger;
use App\Booking\Application\RetryOvertimeCharges\RetryOvertimeCharges;
use App\Booking\Domain\Entity\Reservation;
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

#[CoversClass(RetryOvertimeCharges::class)]
final class RetryOvertimeChargesTest extends TestCase
{
    use BookingFixtures;

    private InMemoryReservationRepository $reservations;
    private InMemoryPaymentGateway $gateway;
    private RetryOvertimeCharges $retry;

    protected function setUp(): void
    {
        $this->reservations = new InMemoryReservationRepository();
        $this->gateway = new InMemoryPaymentGateway();
        $this->retry = new RetryOvertimeCharges(
            $this->reservations,
            new OvertimeCharger($this->gateway, new PaymentCustomerResolver($this->gateway, new InMemoryCustomerRepository()), new NullLogger()),
        );
    }

    /**
     * A completed reservation whose first overtime charge was declined at $attemptedAt.
     */
    private function declined(string $attemptedAt, PaymentStatus $status = PaymentStatus::FAILED): Reservation
    {
        $reservation = $this->reservation($this->customer('cus_1'), $this->locker(), '-1 day', '-1 day 2 hours');
        $reservation->recordPayment('pi_initial', PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $reservation->confirmPayment();
        $reservation->recordPaymentMethod('pm_card');
        $reservation->start();
        $reservation->complete(new \DateTimeImmutable('-1 day 3 hours'), 60, 600);
        $this->reservations->add($reservation);
        $reservation->startOvertimeChargeAttempt(new \DateTimeImmutable($attemptedAt));
        $reservation->recordOvertimePayment(null, $status);

        return $reservation;
    }

    public function testADeclinedChargeIsRetriedWithANewIdempotencyKey(): void
    {
        $reservation = $this->declined('-7 hours');

        self::assertSame(['retried' => 1, 'paid' => 1], ($this->retry)(new \DateTimeImmutable()));

        /** @var PaymentRequest $charge */
        [$charge] = $this->gateway->callsTo('chargeOffSession');
        self::assertSame('overtime-'.$reservation->getId().'-2', $charge->idempotencyKey);
        self::assertSame('pm_card', $charge->paymentMethodId);
        self::assertSame(PaymentStatus::SUCCEEDED, $reservation->getOvertimePaymentStatus());
        self::assertFalse($reservation->hasOutstandingOvertime());
    }

    public function testARecentAttemptIsNotRetriedYet(): void
    {
        $this->declined('-1 hour');

        self::assertSame(['retried' => 0, 'paid' => 0], ($this->retry)(new \DateTimeImmutable()));
        self::assertSame([], $this->gateway->calls);
    }

    public function testRetriesStopAfterTheLastAttempt(): void
    {
        $reservation = $this->declined('-7 hours');
        $this->gateway->failing = true;

        ($this->retry)(new \DateTimeImmutable());
        ($this->retry)(new \DateTimeImmutable('+7 hours'));
        ($this->retry)(new \DateTimeImmutable('+14 hours'));

        self::assertSame(RetryOvertimeCharges::MAX_ATTEMPTS, $reservation->getOvertimeChargeAttempts());
        self::assertTrue($reservation->hasOutstandingOvertime());
    }

    public function testAChargeWaitingForTheCustomerIsNotRetried(): void
    {
        $this->declined('-7 hours', PaymentStatus::REQUIRES_ACTION);

        self::assertSame(['retried' => 0, 'paid' => 0], ($this->retry)(new \DateTimeImmutable()));
    }

    public function testTheOvertimeOfAnAnonymizedCustomerIsNotRetried(): void
    {
        $reservation = $this->declined('-7 hours');
        $reservation->getCustomer()?->anonymize(new \DateTimeImmutable());

        self::assertSame(['retried' => 0, 'paid' => 0], ($this->retry)(new \DateTimeImmutable()));
    }
}
