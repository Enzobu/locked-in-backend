<?php

namespace App\Tests\Unit\Payment\Application;

use App\Booking\Application\CreateReservation\CreateReservation;
use App\Booking\Application\ReservationAvailabilityChecker;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\LockerNotFound;
use App\Booking\Domain\Exception\SlotAlreadyBooked;
use App\Booking\Domain\Service\ReservationPricingService;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Enum\LegalDocument;
use App\Identity\Domain\Exception\LegalTermsNotAccepted;
use App\Payment\Application\CreatePaymentIntent\CreatePaymentIntent;
use App\Payment\Application\CreatePaymentIntent\CreatePaymentIntentCommand;
use App\Payment\Application\PaymentCustomerResolver;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Exception\InvalidPaymentAmount;
use App\Payment\Domain\Exception\MissingPaymentConsent;
use App\Payment\Domain\Exception\PaymentInitiationFailed;
use App\Payment\Domain\PaymentAmountPolicy;
use App\Payment\Domain\Port\PaymentRequest;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\Identity\InMemoryLegalAcceptanceRepository;
use App\Tests\Double\Identity\LegalFixtures;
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
    private InMemoryLegalAcceptanceRepository $acceptances;

    protected function setUp(): void
    {
        $this->acceptances = new InMemoryLegalAcceptanceRepository();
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
            LegalFixtures::terms($this->acceptances),
            LegalFixtures::catalog(),
        );
        $this->customer = $this->customer();
        LegalFixtures::terms($this->acceptances)->accept($this->customer, LegalFixtures::CURRENT_VERSIONS, new \DateTimeImmutable());
        $this->lockers->add(7, $this->locker(1200));
    }

    private function command(string $startsAt = 'tomorrow 10:00', string $endsAt = 'tomorrow 12:00', int $lockerId = 7, bool $consent = true): CreatePaymentIntentCommand
    {
        return new CreatePaymentIntentCommand($this->customer, $lockerId, new \DateTimeImmutable($startsAt), new \DateTimeImmutable($endsAt), $consent);
    }

    /**
     * #92: the consent and the version of the terms of sale are stored on the reservation.
     */
    public function testTheOffSessionConsentIsRecorded(): void
    {
        $reservation = ($this->createPaymentIntent)($this->command())->reservation;

        self::assertTrue($reservation->hasOffSessionConsent());
        self::assertSame('v1', $reservation->getOffSessionConsentTermsVersion());
    }

    public function testNoBookingWithoutTheOffSessionConsent(): void
    {
        $this->expectException(MissingPaymentConsent::class);

        try {
            ($this->createPaymentIntent)($this->command(consent: false));
        } finally {
            self::assertSame([], $this->reservations->reservations);
        }
    }

    public function testNoBookingBeforeTheCurrentLegalTermsAreAccepted(): void
    {
        $this->customer = $this->customer();

        try {
            ($this->createPaymentIntent)($this->command());
            self::fail('The legal terms must be accepted first.');
        } catch (LegalTermsNotAccepted $e) {
            self::assertSame([LegalDocument::TERMS_OF_SERVICE, LegalDocument::TERMS_OF_SALE, LegalDocument::PRIVACY_POLICY], $e->pending);
        }
        self::assertSame([], $this->reservations->reservations);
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

    /**
     * #83: no orphan PENDING reservation holding the slot after a provider failure.
     */
    public function testAProviderFailureReleasesTheSlot(): void
    {
        $this->gateway->failing = true;

        try {
            ($this->createPaymentIntent)($this->command());
            self::fail('The provider failure must be reported.');
        } catch (PaymentInitiationFailed $e) {
            self::assertSame('Unable to create payment intent.', $e->getMessage());
            self::assertFalse($e->isProviderUnavailable());
        }

        [$failed] = array_values($this->reservations->reservations);
        self::assertSame(ReservationStatus::CANCELLED, $failed->getStatus());
        self::assertSame(PaymentStatus::FAILED, $failed->getPaymentStatus());

        $this->gateway->failing = false;
        $retry = ($this->createPaymentIntent)($this->command());
        self::assertFalse($retry->reused);
        self::assertNotSame($failed, $retry->reservation);
        self::assertNotNull($retry->clientSecret);
    }

    public function testAnUnavailableProviderIsReportedAsSuch(): void
    {
        $this->gateway->failing = true;
        $this->gateway->unavailable = true;

        try {
            ($this->createPaymentIntent)($this->command());
            self::fail('The provider failure must be reported.');
        } catch (PaymentInitiationFailed $e) {
            self::assertTrue($e->isProviderUnavailable());
        }
    }

    public function testAHeldReservationWithoutPaymentGetsItWithTheSameKey(): void
    {
        $first = ($this->createPaymentIntent)($this->command());
        // As if the process stopped between the provider call and the save.
        $first->reservation->recordPayment(null, PaymentStatus::REQUIRES_PAYMENT_METHOD);

        $retry = ($this->createPaymentIntent)($this->command());

        self::assertTrue($retry->reused);
        self::assertSame($first->reservation, $retry->reservation);
        self::assertSame('pi_2', $retry->reservation->getPaymentIntentId());
        self::assertSame('pi_2_secret', $retry->clientSecret);
        $keys = array_map(static fn (PaymentRequest $request): ?string => $request->idempotencyKey, $this->gateway->callsTo('createPayment'));
        self::assertSame(['pi-resv-'.$first->reservation->getId(), 'pi-resv-'.$first->reservation->getId()], $keys);
    }

    /**
     * #83: Stripe refuses less than 0.50 EUR; a cheaper booking is charged the minimum.
     */
    public function testABookingPricedUnderTheMinimumIsChargedTheMinimum(): void
    {
        // 20 cents per hour, 2 hours: 40 cents.
        $this->lockers->add(9, $this->locker(20));

        $result = ($this->createPaymentIntent)($this->command(lockerId: 9));

        self::assertSame(PaymentAmountPolicy::MINIMUM_CENTS, $result->reservation->getPlannedAmountCents());
        /** @var PaymentRequest $request */
        [$request] = $this->gateway->callsTo('createPayment');
        self::assertSame(50, $request->amountCents);
    }

    public function testThePaymentMethodIsSavedForTheOvertime(): void
    {
        ($this->createPaymentIntent)($this->command());

        /** @var PaymentRequest $request */
        [$request] = $this->gateway->callsTo('createPayment');
        self::assertTrue($request->savePaymentMethod);
    }

    public function testTheProviderCustomerIsCreatedWithAnIdempotencyKey(): void
    {
        ($this->createPaymentIntent)($this->command());

        [[$email, $name, $key]] = $this->gateway->callsTo('createCustomer');
        self::assertSame($this->customer->getEmail(), $email);
        self::assertSame('Ada Lovelace', $name);
        self::assertMatchesRegularExpression('/^customer-'.$this->customer->getId().'-[0-9a-f]{16}$/', (string) $key);
    }

    public function testAnotherCustomerCannotTakeAHeldSlot(): void
    {
        ($this->createPaymentIntent)($this->command());
        $this->customer = $this->customer();
        LegalFixtures::terms($this->acceptances)->accept($this->customer, LegalFixtures::CURRENT_VERSIONS, new \DateTimeImmutable());

        $this->expectException(SlotAlreadyBooked::class);
        ($this->createPaymentIntent)($this->command('tomorrow 11:00', 'tomorrow 13:00'));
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
