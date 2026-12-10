<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\ReservationRefunder;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Exception\InvalidRefundAmount;
use App\Booking\Domain\Exception\NothingToRefund;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Double\InMemoryReservationRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(ReservationRefunder::class)]
#[CoversClass(Reservation::class)]
final class ReservationRefunderTest extends TestCase
{
    use BookingFixtures;

    private InMemoryPaymentGateway $gateway;
    private ReservationRefunder $refunder;
    private InMemoryReservationRepository $reservations;

    protected function setUp(): void
    {
        $this->gateway = new InMemoryPaymentGateway();
        $this->refunder = new ReservationRefunder($this->gateway, new NullLogger());
        $this->reservations = new InMemoryReservationRepository();
    }

    private function paid(): Reservation
    {
        $reservation = $this->reservation($this->customer(), $this->locker(), '+1 day', '+1 day 2 hours');
        $reservation->recordPayment('pi_1', PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $reservation->confirmPayment();

        return $this->reservations->add($reservation);
    }

    public function testAFullRefundIsAPlainRefundWithTheReservationKey(): void
    {
        $reservation = $this->paid();

        $result = $this->refunder->refund($reservation);

        self::assertTrue($result->isAccepted());
        self::assertSame([['paymentId' => 'pi_1', 'idempotencyKey' => 'refund-'.$reservation->getId(), 'amountCents' => null]], $this->gateway->refundRequests);
        self::assertSame(2400, $reservation->getRefundAmountCents());
        self::assertSame(0, $reservation->getRefundableAmountCents());
        self::assertSame(RefundStatus::SUCCEEDED, $reservation->getRefundStatus());
    }

    public function testPartialRefundsAddUpWithTheirOwnKeys(): void
    {
        $reservation = $this->paid();
        $id = $reservation->getId();

        $this->refunder->refund($reservation, 1000);
        $this->refunder->refund($reservation, 500);
        // What is left: everything else.
        $this->refunder->refund($reservation);

        self::assertSame(
            [['refund-'.$id, 1000], ['refund-'.$id.'-2', 500], ['refund-'.$id.'-3', 900]],
            array_map(static fn (array $r) => [$r['idempotencyKey'], $r['amountCents']], $this->gateway->refundRequests),
        );
        self::assertSame(2400, $reservation->getRefundAmountCents());
        self::assertSame(3, $reservation->getRefundRequests());
    }

    public function testAnAmountAboveWhatIsLeftIsRefused(): void
    {
        $reservation = $this->paid();
        $this->refunder->refund($reservation, 2000);

        try {
            $this->refunder->refund($reservation, 401);
            self::fail('Only 400 cents are left.');
        } catch (InvalidRefundAmount $e) {
            self::assertSame(400, $e->refundableAmountCents);
        }
        self::assertCount(1, $this->gateway->refundRequests);
    }

    public function testAZeroAmountIsRefused(): void
    {
        $this->expectException(InvalidRefundAmount::class);
        $this->refunder->refund($this->paid(), 0);
    }

    public function testAnUnpaidReservationHasNothingToRefund(): void
    {
        $reservation = $this->reservations->add($this->reservation($this->customer(), $this->locker(), '+1 day', '+1 day 2 hours'));

        $this->expectException(NothingToRefund::class);
        $this->refunder->refund($reservation);
    }

    public function testAFullyRefundedReservationHasNothingLeft(): void
    {
        $reservation = $this->paid();
        $this->refunder->refund($reservation);

        $this->expectException(NothingToRefund::class);
        $this->refunder->refund($reservation, 1);
    }

    public function testAProviderFailureIsRecordedWithoutChangingTheTotal(): void
    {
        $reservation = $this->paid();
        $this->refunder->refund($reservation, 1000);
        $this->gateway->failing = true;
        $this->gateway->unavailable = true;

        $result = $this->refunder->refund($reservation, 500);

        self::assertFalse($result->isAccepted());
        self::assertTrue($result->providerUnavailable);
        self::assertSame(RefundStatus::FAILED, $reservation->getRefundStatus());
        self::assertSame(1000, $reservation->getRefundAmountCents());
        self::assertSame(1400, $reservation->getRefundableAmountCents());
    }

    public function testTheRefundedTotalNeverExceedsTheAmountPaid(): void
    {
        $reservation = $this->paid();
        // The provider reports more than asked (a replayed key, for instance).
        $this->gateway->refundAmountCents = 9999;

        $this->refunder->refund($reservation, 1000);

        self::assertSame(1000, $reservation->getRefundAmountCents());
    }
}
