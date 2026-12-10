<?php

namespace App\Tests\Functional;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use Doctrine\DBAL\DriverManager;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Process\Process;

/**
 * Double booking under concurrency (#73): the locker row is locked
 * (SELECT … FOR UPDATE) while the overlap is checked and the reservation
 * inserted, so concurrent bookings of the same locker are serialised.
 */
final class ReservationConcurrencyTest extends AbstractApiTestCase
{
    /**
     * Several bookings of the same slot started at the same instant, each in
     * its own process and database connection: exactly one wins.
     */
    public function testParallelBookingsOfTheSameSlotLetOnlyOneThrough(): void
    {
        $customers = [$this->createCustomer('a@test.com'), $this->createCustomer('b@test.com'), $this->createCustomer('c@test.com')];
        $locker = $this->createLocker();
        $notBefore = microtime(true) + 3;

        $processes = [];
        foreach ($customers as $customer) {
            $process = new Process(
                [PHP_BINARY, __DIR__.'/Concurrency/book-slot.php', (string) $customer->getId(), (string) $locker->getId(), $this->iso($this->future(1, 10)), $this->iso($this->future(1, 12)), (string) $notBefore],
                null,
                ['APP_ENV' => 'test'],
            );
            $process->start();
            $processes[] = $process;
        }

        $outputs = [];
        foreach ($processes as $process) {
            $process->wait();
            $outputs[] = trim($process->getOutput().$process->getErrorOutput());
        }
        sort($outputs);

        self::assertSame(['booked', 'conflict', 'conflict'], $outputs);
        $this->em->clear();
        self::assertCount(1, $this->em->getRepository(Reservation::class)->findBy(['locker' => $locker->getId()]));
    }

    /**
     * While another transaction holds the locker lock, a booking waits for it
     * and then sees the reservation that transaction inserted.
     */
    public function testABookingWaitsForTheLockerLockAndSeesTheConcurrentReservation(): void
    {
        $this->useInMemoryPaymentGateway();
        $customer = $this->createCustomer();
        $other = $this->createCustomer('other@test.com');
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);

        $concurrent = DriverManager::getConnection($this->em->getConnection()->getParams());
        $concurrent->beginTransaction();
        $concurrent->executeQuery('SELECT id FROM locker WHERE id = ? FOR UPDATE', [$locker->getId()]);

        // The booking cannot take the lock: it gives up after one second.
        $this->em->getConnection()->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
        $blocked = $this->holdSlot($token, $locker->getId(), $this->future(1, 10), $this->future(1, 12));
        self::assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $blocked->getStatusCode());
        self::assertStringContainsString('Lock wait timeout', $blocked->getContent(false));

        // The lock holder books the slot and commits.
        $concurrent->insert('reservation', [
            'customer_id' => $other->getId(),
            'locker_id' => $locker->getId(),
            'starts_at' => $this->future(1, 10)->format('Y-m-d H:i:s'),
            'ends_at' => $this->future(1, 12)->format('Y-m-d H:i:s'),
            'status' => ReservationStatus::CONFIRMED->value,
            'planned_amount_cents' => 2400,
            'currency' => 'eur',
            'payment_status' => 'succeeded',
            'overtime_minutes' => 0,
            'overtime_amount_cents' => 0,
            'overtime_payment_status' => 'none',
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            'updated_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
        $concurrent->commit();
        $concurrent->close();

        $retry = $this->holdSlot($token, $locker->getId(), $this->future(1, 10), $this->future(1, 12));
        self::assertSame(Response::HTTP_CONFLICT, $retry->getStatusCode());
    }
}
