<?php

namespace App\Tests\Unit\Payment\Application;

use App\Booking\Application\CreateReservation\CreateReservation;
use App\Booking\Application\ReservationAvailabilityChecker;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\LockerNotFound;
use App\Booking\Domain\Exception\SlotAlreadyBooked;
use App\Booking\Domain\Service\ReservationPricingService;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Application\CreatePaymentIntent\CreatePaymentIntent;
use App\Payment\Application\CreatePaymentIntent\CreatePaymentIntentCommand;
use App\Payment\Application\PaymentCustomerResolver;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Exception\InvalidPaymentAmount;
use App\Payment\Domain\Exception\PaymentInitiationFailed;
use App\Payment\Domain\Port\PaymentRequest;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\ImmediateTransactionManager;
use App\Tests\Double\InMemoryLockerLookup;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Double\InMemoryReservationRepository;
use App\Tests\Unit\Identity\Application\InMemoryCustomerRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(CreatePaymentIntent::class)]
final class CreatePaymentIntentTest extends TestCase
{
    use BookingFixtures;

    private InMemoryLockerLookup $lockers;
    private InMemoryReservationRepository $reservations;
    private InMemoryPaymentGateway $gateway;
    private CreatePaymentIntent $createPaymentIntent;
    private Customer $customer;

    protected function setUp(): void
    {
        $this->lockers = new InMemoryLockerLookup();
        $this->reservations = new InMemoryReservationRepository();
        $this->gateway = new InMemoryPaymentGateway();
        $this->createPaymentIntent = new CreatePaymentIntent(
            $this->lockers,
            $this->reservations,
            new ReservationPricingService(),
            new CreateReservation(
                $this->lockers,
                $this->reservations,
                new ReservationAvailabilityChecker($this->reservations),
                new ImmediateTransactionManager(),
            ),
            $this->gateway,
            new PaymentCustomerResolver($this->gateway, new InMemoryCustomerRepository()),
            new NullLogger(),
        );
        $this->customer = $this->customer();
        $this->lockers->add(7, $this->locker(1200));
    }

    private function command(string $startsAt = '2030-01-01 10:00', string $endsAt = '2030-01-01 12:00', int $lockerId = 7): CreatePaymentIntentCommand
    {
        return new CreatePaymentIntentCommand($this->customer, $lockerId, new \DateTimeImmutable($startsAt), new \DateTimeImmutable($endsAt));
    }

    public function testHoldsThePricedSlotAndCreatesThePayment(): void
    {
        $result = ($this->createPaymentIntent)($this->command());

        $reservation = $result->reservation;
        self::assertFalse($result->reused);
        self::assertSame(ReservationStatus::PENDING, $reservation->getStatus());
        self::assertSame(2400, $reservation->getPlannedAmountCents());
        self::assertSame('pi_2', $reservation->getPaymentIntentId());
        self::assertSame(PaymentStatus::REQUIRES_PAYMENT_METHOD, $reservation->getPaymentStatus());
        self::assertSame('pi_2_secret', $result->clientSecret);

        /** @var PaymentRequest $request */
        [$request] = $this->gateway->callsTo('createPayment');
        self::assertSame(2400, $request->amountCents);
        self::assertSame('eur', $request->currency);
        self::assertSame('cus_1', $request->customerId);
        self::assertSame('pi-resv-'.$reservation->getId(), $request->idempotencyKey);
        self::assertSame([
            'reservation_id' => (string) $reservation->getId(),
            'flow' => 'initial',
            'customer_id' => (string) $this->customer->getId(),
            'locker_id' => '7',
        ], $request->metadata);
    }

    public function testADuplicateRequestReusesThePendingReservation(): void
    {
        $first = ($this->createPaymentIntent)($this->command());

        $second = ($this->createPaymentIntent)($this->command());

        self::assertTrue($second->reused);
        self::assertSame($first->reservation, $second->reservation);
        self::assertSame('pi_2_secret', $second->clientSecret);
        self::assertCount(1, $this->reservations->reservations);
        self::assertCount(1, $this->gateway->callsTo('createPayment'));
    }

    public function testAProviderFailureKeepsTheSlotHeldForARetry(): void
    {
        $this->gateway->failing = true;

        try {
            ($this->createPaymentIntent)($this->command());
            self::fail('The provider failure must be reported.');
        } catch (PaymentInitiationFailed $e) {
            self::assertSame('Unable to create payment intent.', $e->getMessage());
        }

        self::assertCount(1, $this->reservations->reservations);

        $this->gateway->failing = false;
        $retry = ($this->createPaymentIntent)($this->command());
        self::assertTrue($retry->reused);
        self::assertNull($retry->clientSecret);
    }

    public function testAnotherCustomerCannotTakeAHeldSlot(): void
    {
        ($this->createPaymentIntent)($this->command());
        $this->customer = $this->customer();

        $this->expectException(SlotAlreadyBooked::class);
        ($this->createPaymentIntent)($this->command('2030-01-01 11:00', '2030-01-01 13:00'));
    }

    public function testAFreeLockerCannotBePaidFor(): void
    {
        $this->lockers->add(8, $this->locker(0));

        $this->expectException(InvalidPaymentAmount::class);
        ($this->createPaymentIntent)($this->command(lockerId: 8));
    }

    public function testRejectsAnUnknownLocker(): void
    {
        $this->expectException(LockerNotFound::class);
        ($this->createPaymentIntent)($this->command(lockerId: 404));
    }
}
