<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\SettleOvertime\SettleOvertime;
use App\Booking\Application\SettleOvertime\SettleOvertimeCommand;
use App\Booking\Application\SettleOvertime\SettleOvertimeResult;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Exception\NoOutstandingOvertime;
use App\Booking\Domain\Exception\OvertimePaymentUnavailable;
use App\Booking\Domain\Exception\ReservationNotFound;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Application\PaymentCustomerResolver;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Port\PaymentIntent;
use App\Payment\Domain\Port\PaymentRequest;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Double\InMemoryReservationRepository;
use App\Tests\Unit\Identity\Application\InMemoryCustomerRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SettleOvertime::class)]
final class SettleOvertimeTest extends TestCase
{
    use BookingFixtures;

    private InMemoryReservationRepository $reservations;
    private InMemoryPaymentGateway $gateway;
    private SettleOvertime $settle;
    private Customer $owner;

    protected function setUp(): void
    {
        $this->reservations = new InMemoryReservationRepository();
        $this->gateway = new InMemoryPaymentGateway();
        $this->settle = new SettleOvertime(
            $this->reservations,
            $this->gateway,
            new PaymentCustomerResolver($this->gateway, new InMemoryCustomerRepository()),
        );
        $this->owner = $this->customer('cus_1');
    }

    private function closedWithOvertime(?string $overtimePaymentId, PaymentStatus $status): Reservation
    {
        $reservation = $this->reservation($this->owner, $this->locker(), '-1 day', '-1 day 2 hours');
        $reservation->recordPayment('pi_initial', PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $reservation->confirmPayment();
        $reservation->start();
        $reservation->complete(new \DateTimeImmutable('-1 day 3 hours'), 60, 600);
        $this->reservations->add($reservation);
        $reservation->startOvertimeChargeAttempt(new \DateTimeImmutable('-1 day'));
        $reservation->recordOvertimePayment($overtimePaymentId, $status);

        return $reservation;
    }

    private function settle(Reservation $reservation, ?Customer $by = null): SettleOvertimeResult
    {
        return ($this->settle)(new SettleOvertimeCommand((int) $reservation->getId(), $by ?? $this->owner));
    }

    public function testADeclinedOvertimeIsPaidWithANewPayment(): void
    {
        $reservation = $this->closedWithOvertime(null, PaymentStatus::FAILED);

        $result = $this->settle($reservation);

        /** @var PaymentRequest $request */
        [$request] = $this->gateway->callsTo('createPayment');
        self::assertSame(600, $request->amountCents);
        self::assertSame('overtime', $request->metadata['flow']);
        self::assertSame('overtime-'.$reservation->getId().'-2', $request->idempotencyKey);
        self::assertNotNull($result->clientSecret);
        self::assertSame($reservation->getOvertimePaymentIntentId().'_secret', $result->clientSecret);
        // Still unpaid until the webhook reports the success.
        self::assertTrue($reservation->hasOutstandingOvertime());
    }

    public function testAPaymentWaitingForAuthenticationIsReused(): void
    {
        $reservation = $this->closedWithOvertime('pi_3ds', PaymentStatus::REQUIRES_ACTION);
        $this->gateway->payments['pi_3ds'] = new PaymentIntent('pi_3ds', PaymentStatus::REQUIRES_ACTION, 'pi_3ds_secret');

        $result = $this->settle($reservation);

        self::assertSame('pi_3ds_secret', $result->clientSecret);
        self::assertSame([], $this->gateway->callsTo('createPayment'));
        self::assertSame('pi_3ds', $reservation->getOvertimePaymentIntentId());
    }

    public function testNothingToPay(): void
    {
        $reservation = $this->closedWithOvertime('pi_paid', PaymentStatus::SUCCEEDED);

        $this->expectException(NoOutstandingOvertime::class);
        $this->settle($reservation);
    }

    public function testAnotherCustomersReservationIsNotFound(): void
    {
        $reservation = $this->closedWithOvertime(null, PaymentStatus::FAILED);

        $this->expectException(ReservationNotFound::class);
        $this->settle($reservation, $this->customer());
    }

    public function testAnUnavailableProviderCanBeRetriedWithANewKey(): void
    {
        $reservation = $this->closedWithOvertime(null, PaymentStatus::FAILED);
        $this->gateway->failing = true;

        try {
            $this->settle($reservation);
            self::fail('The provider failure must be reported.');
        } catch (OvertimePaymentUnavailable) {
        }

        $this->gateway->failing = false;
        $this->settle($reservation);

        $requests = $this->gateway->callsTo('createPayment');
        self::assertSame('overtime-'.$reservation->getId().'-3', $requests[1]->idempotencyKey);
    }
}
