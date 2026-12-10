<?php

namespace App\Tests\Functional;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Tests\Double\InMemoryPaymentGateway;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Response;

/**
 * app:reservations:expire turns stale unpaid holds into EXPIRED, cancels
 * their payment at the provider and frees the locker (#74).
 */
final class ReservationExpirationTest extends AbstractApiTestCase
{
    private InMemoryPaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = $this->useInMemoryPaymentGateway();
    }

    private function runExpire(int $olderThanMinutes): void
    {
        $application = new Application(self::$kernel);
        $tester = new CommandTester($application->find('app:reservations:expire'));
        $tester->execute(['--older-than' => (string) $olderThanMinutes]);
        $tester->assertCommandIsSuccessful();
    }

    public function testStalePendingIsExpiredItsPaymentCancelledAndSlotFreed(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);

        $a = $this->holdSlot($token, $locker->getId(), $this->future(1, 10), $this->future(1, 12))->toArray();

        $this->runExpire(0);

        $this->em->clear();
        self::assertSame(ReservationStatus::EXPIRED, $this->em->find(Reservation::class, $a['reservationId'])->getStatus());
        self::assertSame([$a['paymentIntentId']], $this->gateway->callsTo('cancelPayment'));

        self::assertSame(
            Response::HTTP_CREATED,
            $this->holdSlot($token, $locker->getId(), $this->future(1, 10), $this->future(1, 12))->getStatusCode(),
        );
    }

    public function testFreshPendingIsNotExpired(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);

        $a = $this->holdSlot($token, $locker->getId(), $this->future(1, 10), $this->future(1, 12))->toArray();

        $this->runExpire(60); // only expire holds older than 1h; this one is brand new

        $this->em->clear();
        self::assertSame(ReservationStatus::PENDING, $this->em->find(Reservation::class, $a['reservationId'])->getStatus());
        self::assertSame([], $this->gateway->callsTo('cancelPayment'));
    }
}
