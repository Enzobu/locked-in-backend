<?php

namespace App\Tests\Unit\Identity\Application;

use App\Booking\Domain\Entity\Reservation;
use App\Identity\Application\AnonymizeCustomer\AnonymizeCustomer;
use App\Identity\Domain\Entity\Address;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Exception\AccountDeletionBlocked;
use App\Notification\Domain\Entity\PushDevice;
use App\Notification\Domain\Enum\PushPlatform;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Double\InMemoryReservationRepository;
use App\Tests\Double\Notification\InMemoryPushDeviceRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AnonymizeCustomerTest extends TestCase
{
    use BookingFixtures;

    private InMemoryCustomerRepository $customers;
    private InMemoryReservationRepository $reservations;
    private InMemoryPaymentGateway $gateway;
    private AnonymizeCustomer $anonymize;
    private InMemoryPushDeviceRepository $pushDevices;
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->customers = new InMemoryCustomerRepository();
        $this->reservations = new InMemoryReservationRepository();
        $this->gateway = new InMemoryPaymentGateway();
        $this->pushDevices = new InMemoryPushDeviceRepository();
        $this->anonymize = new AnonymizeCustomer($this->customers, $this->reservations, $this->gateway, $this->pushDevices);
        $this->now = new \DateTimeImmutable('2026-12-10 12:00:00');
    }

    private function customerWithData(?string $stripeId = 'cus_42'): Customer
    {
        $customer = $this->customer($stripeId)->setBirthDate(new \DateTimeImmutable('1990-05-06'));
        $customer->setPassword('hashed:secret');
        $customer->setPhone('+33612345678');
        $customer->requestEmailChange('next@test.com');
        $customer->addAddress((new Address())->setStreet('Rue X')->setCity('Lyon')->setCountry('FR'));
        $this->customers->customers[] = $customer;

        return $customer;
    }

    private function reservationOf(Customer $customer): Reservation
    {
        return $this->reservations->add($this->reservation($customer, $this->locker(), '2026-12-01 10:00', '2026-12-01 12:00'));
    }

    public function testErasesThePersonalDataAndKeepsTheReservations(): void
    {
        $customer = $this->customerWithData();
        $past = $this->reservationOf($customer);
        $past->recordPayment('pi_1', PaymentStatus::SUCCEEDED);
        $past->confirmPayment();
        $past->complete(new \DateTimeImmutable('2026-12-01 12:00'), 0, 0);

        ($this->anonymize)($customer, $this->now);

        self::assertSame(sprintf('anonymized-%d@anonymized.invalid', $customer->getId()), $customer->getEmail());
        self::assertSame(Customer::ANONYMIZED_NAME, $customer->getFirstname());
        self::assertSame(Customer::ANONYMIZED_NAME, $customer->getLastname());
        self::assertNull($customer->getBirthDate());
        self::assertNull($customer->getPhone());
        self::assertNull($customer->getPendingEmail());
        self::assertStringNotContainsString('secret', (string) $customer->getPassword());
        self::assertCount(0, $customer->getAddresses());
        self::assertNull($customer->getStripeCustomerId());
        self::assertTrue($customer->isDeleted());
        self::assertEquals($this->now, $customer->getDeletedAt());
        self::assertEquals($this->now, $customer->getAnonymizedAt());
        self::assertSame(1, $this->customers->saveCount);

        // The accounting record is kept, linked to the anonymized customer.
        self::assertSame($customer, $this->reservations->findById((int) $past->getId())?->getCustomer());
        self::assertSame('pi_1', $past->getPaymentIntentId());
    }

    public function testForgetsThePushTokensOfTheCustomersDevices(): void
    {
        $customer = $this->customerWithData();
        $other = $this->customerWithData('cus_other');
        $this->pushDevices->save(new PushDevice($customer, 'token-a', PushPlatform::ANDROID, $this->now));
        $this->pushDevices->save(new PushDevice($other, 'token-b', PushPlatform::IOS, $this->now));

        ($this->anonymize)($customer, $this->now);

        self::assertNull($this->pushDevices->findOneByToken('token-a'));
        self::assertNotNull($this->pushDevices->findOneByToken('token-b'));
    }

    public function testDeletesTheCustomerAtThePaymentProvider(): void
    {
        ($this->anonymize)($this->customerWithData('cus_42'), $this->now);

        self::assertSame(['cus_42'], $this->gateway->callsTo('deleteCustomer'));
    }

    public function testCustomerWithoutProviderAccountSkipsTheProvider(): void
    {
        ($this->anonymize)($this->customerWithData(null), $this->now);

        self::assertSame([], $this->gateway->calls);
    }

    public function testProviderFailureLeavesTheAccountUntouched(): void
    {
        $customer = $this->customerWithData();
        $this->gateway->failing = true;

        try {
            ($this->anonymize)($customer, $this->now);
            self::fail('PaymentGatewayFailure expected.');
        } catch (PaymentGatewayFailure) {
        }

        self::assertSame('customer1@test.com', $customer->getEmail());
        self::assertSame('cus_42', $customer->getStripeCustomerId());
        self::assertFalse($customer->isAnonymized());
        self::assertSame(0, $this->customers->saveCount);
    }

    /**
     * @return iterable<string, array{callable(Reservation): void}>
     */
    public static function unsettledReservations(): iterable
    {
        yield 'pending payment' => [static function (Reservation $r): void {
        }];
        yield 'confirmed' => [static function (Reservation $r): void {
            $r->confirmPayment();
        }];
        yield 'in use' => [static function (Reservation $r): void {
            $r->confirmPayment();
            $r->start();
        }];
        yield 'overtime charge in progress' => [static function (Reservation $r): void {
            $r->confirmPayment();
            $r->complete(new \DateTimeImmutable('2026-12-01 13:00'), 60, 600);
        }];
    }

    /**
     * @param callable(Reservation): void $state
     */
    #[DataProvider('unsettledReservations')]
    public function testRefusedWhileAReservationIsUnsettled(callable $state): void
    {
        $customer = $this->customerWithData();
        $reservation = $this->reservationOf($customer);
        $state($reservation);

        try {
            ($this->anonymize)($customer, $this->now);
            self::fail('AccountDeletionBlocked expected.');
        } catch (AccountDeletionBlocked $e) {
            self::assertSame([$reservation->getId()], $e->reservationIds);
        }

        self::assertFalse($customer->isAnonymized());
        self::assertSame([], $this->gateway->calls);
        self::assertSame(0, $this->customers->saveCount);
    }

    public function testCancelledAndExpiredReservationsDoNotBlock(): void
    {
        $customer = $this->customerWithData();
        $this->reservationOf($customer)->cancel($this->now);
        $this->reservationOf($customer)->expire();

        ($this->anonymize)($customer, $this->now);

        self::assertTrue($customer->isAnonymized());
    }

    public function testAnotherCustomersReservationDoesNotBlock(): void
    {
        $customer = $this->customerWithData();
        $this->reservationOf($this->customer());

        ($this->anonymize)($customer, $this->now);

        self::assertTrue($customer->isAnonymized());
    }

    public function testAlreadyAnonymizedCustomerIsLeftAsIs(): void
    {
        $customer = $this->customerWithData();
        ($this->anonymize)($customer, $this->now);
        $this->gateway->calls = [];

        ($this->anonymize)($customer, $this->now->modify('+1 day'));

        self::assertEquals($this->now, $customer->getAnonymizedAt());
        self::assertSame([], $this->gateway->calls);
        self::assertSame(1, $this->customers->saveCount);
    }
}
