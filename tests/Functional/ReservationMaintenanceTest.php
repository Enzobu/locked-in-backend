<?php

namespace App\Tests\Functional;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Infrastructure\Scheduler\ReservationMaintenanceSchedule;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Tests\Double\InMemoryPaymentGateway;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Scheduler\Generator\MessageContext;

/**
 * Scheduled lifecycle jobs (#74, #75): automatic completion of the ended
 * reservations, retries of the declined overtime charges, and their schedule.
 */
final class ReservationMaintenanceTest extends AbstractApiTestCase
{
    use ReservationFactory;

    private InMemoryPaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = $this->useInMemoryPaymentGateway();
    }

    /**
     * @param array<string, string> $options
     */
    private function runCommand(string $command, array $options = []): string
    {
        $tester = new CommandTester((new Application(self::$kernel))->find($command));
        $tester->execute($options);
        $tester->assertCommandIsSuccessful();

        return $tester->getDisplay();
    }

    private function reload(Reservation $reservation): Reservation
    {
        $this->em->clear();

        return $this->em->find(Reservation::class, $reservation->getId());
    }

    public function testEndedReservationsNobodyClosedAreCompletedAndTheirLockersFreed(): void
    {
        $customer = $this->createCustomer();
        $customer->setStripeCustomerId('cus_1');
        $unusedLocker = $this->createLocker(LockerStatus::RESERVED);
        $overdueLocker = $this->createLocker(LockerStatus::OCCUPIED, priceCents: 1200);
        $unused = $this->createReservation($customer, $unusedLocker, 'confirmed', '-3 hours', '-1 minute');
        $overdue = $this->createReservation($customer, $overdueLocker, 'active', '-5 hours', '-3 hours');
        $running = $this->createReservation($customer, $this->createLocker(LockerStatus::OCCUPIED), 'active', '-1 hour', '+1 hour');

        $display = $this->runCommand('app:reservations:complete-ended');

        self::assertStringContainsString('Completed 1 unused reservation(s) and 1 overdue active reservation(s).', $display);

        $unused = $this->reload($unused);
        self::assertSame(ReservationStatus::COMPLETED, $unused->getStatus());
        self::assertSame(0, $unused->getOvertimeAmountCents());
        self::assertSame(LockerStatus::AVAILABLE, $this->em->find(Locker::class, $unusedLocker->getId())->getStatus());

        $overdue = $this->reload($overdue);
        self::assertSame(ReservationStatus::COMPLETED, $overdue->getStatus());
        self::assertGreaterThan(0, $overdue->getOvertimeAmountCents());
        self::assertSame(PaymentStatus::SUCCEEDED, $overdue->getOvertimePaymentStatus());
        self::assertSame(LockerStatus::AVAILABLE, $this->em->find(Locker::class, $overdueLocker->getId())->getStatus());
        self::assertCount(1, $this->gateway->callsTo('chargeOffSession'));

        self::assertSame(ReservationStatus::ACTIVE, $this->reload($running)->getStatus());
    }

    public function testTheGraceDelayOfActiveReservationsIsAnOption(): void
    {
        $customer = $this->createCustomer();
        $reservation = $this->createReservation($customer, $this->createLocker(), 'active', '-3 hours', '-30 minutes');

        $this->runCommand('app:reservations:complete-ended');
        self::assertSame(ReservationStatus::ACTIVE, $this->reload($reservation)->getStatus());

        $this->runCommand('app:reservations:complete-ended', ['--active-grace' => '15']);
        self::assertSame(ReservationStatus::COMPLETED, $this->reload($reservation)->getStatus());
    }

    public function testDeclinedOvertimeChargesAreRetried(): void
    {
        $customer = $this->createCustomer();
        $customer->setStripeCustomerId('cus_1');
        $reservation = $this->createReservation($customer, $this->createLocker(), 'active', '-1 day', '-1 day 2 hours');
        $reservation->complete(new \DateTimeImmutable('-1 day 3 hours'), 60, 600);
        $reservation->startOvertimeChargeAttempt(new \DateTimeImmutable('-7 hours'));
        $reservation->recordOvertimePayment(null, PaymentStatus::FAILED);
        $this->em->flush();

        $display = $this->runCommand('app:reservations:retry-overtime');

        self::assertStringContainsString('Retried 1 overtime charge(s), 1 paid.', $display);
        $reservation = $this->reload($reservation);
        self::assertSame(PaymentStatus::SUCCEEDED, $reservation->getOvertimePaymentStatus());
        self::assertSame(2, $reservation->getOvertimeChargeAttempts());
    }

    public function testTheJobsAreScheduled(): void
    {
        $schedule = static::getContainer()->get(ReservationMaintenanceSchedule::class)->getSchedule();

        $commands = [];
        foreach ($schedule->getRecurringMessages() as $recurring) {
            foreach ($recurring->getMessages(new MessageContext('reservations', $recurring->getId(), $recurring->getTrigger(), new \DateTimeImmutable())) as $message) {
                self::assertInstanceOf(RunCommandMessage::class, $message);
                $commands[] = $message->input;
            }
        }
        sort($commands);

        self::assertSame(['app:invoices:sync', 'app:payments:purge-processed-events', 'app:payouts:run', 'app:reservations:complete-ended', 'app:reservations:expire', 'app:reservations:retry-overtime', 'app:reservations:send-reminders'], $commands);
    }
}
