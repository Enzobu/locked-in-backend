<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\LockerStateService;
use App\Booking\Application\OpenReservationLocker\LockerOpeningAttempts;
use App\Booking\Application\OpenReservationLocker\OpenReservationLocker;
use App\Booking\Application\OpenReservationLocker\OpenReservationLockerCommand;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\LockerStillOccupied;
use App\Booking\Domain\Exception\OutsideOpeningWindow;
use App\Booking\Domain\Exception\ReservationNotFound;
use App\Booking\Domain\Exception\ReservationNotOpenable;
use App\Booking\Domain\Exception\TooManyOpeningAttempts;
use App\Booking\Domain\Service\LockerAccessPolicy;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Device\Application\OpenLocker\OpenLocker;
use App\Device\Application\RecordRefusedOpening\RecordRefusedOpening;
use App\Device\Domain\Enum\LockerActionStatus;
use App\Device\Domain\Enum\LockerCommandOutcome;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\Device\InMemoryLockerGateway;
use App\Tests\Double\InMemoryReservationRepository;
use App\Tests\Unit\Device\Application\InMemoryLockerActionRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * OpenReservationLocker (#58).
 */
final class OpenReservationLockerTest extends TestCase
{
    use BookingFixtures;

    private InMemoryReservationRepository $reservations;
    private InMemoryLockerGateway $gateway;
    private InMemoryLockerActionRepository $actions;
    private OpenReservationLocker $openReservationLocker;

    protected function setUp(): void
    {
        $this->reservations = new InMemoryReservationRepository();
        $this->gateway = new InMemoryLockerGateway();
        $this->actions = new InMemoryLockerActionRepository();

        $policy = new LockerAccessPolicy();
        $attempts = new LockerOpeningAttempts(
            $this->limiter('customer', 3),
            $this->limiter('locker', 2),
            new RecordRefusedOpening($this->actions),
        );
        $this->openReservationLocker = new OpenReservationLocker(
            $this->reservations,
            $policy,
            $attempts,
            new OpenLocker($this->gateway, $this->actions),
            new LockerStateService($this->reservations),
        );
    }

    public function testOpensTheLockerAndStartsTheReservation(): void
    {
        $customer = $this->customer();
        $reservation = $this->stored($customer, $this->locker());

        $result = ($this->openReservationLocker)(new OpenReservationLockerCommand((int) $reservation->getId(), $customer));

        self::assertSame(LockerCommandOutcome::OPENED, $result->command->outcome);
        self::assertSame($reservation, $result->reservation);
        self::assertSame(ReservationStatus::ACTIVE, $reservation->getStatus());
        self::assertSame(LockerStatus::OCCUPIED, $reservation->getLocker()?->getStatus());
        self::assertSame([$reservation->getLocker()], $this->gateway->openedLockers);
        self::assertSame($reservation, $this->actions->actions[0]->getReservation());
        self::assertSame(LockerActionStatus::SUCCESS, $this->actions->actions[0]->getStatus());
    }

    public function testAFailedCommandKeepsTheReservationConfirmed(): void
    {
        $this->gateway->willAnswer(LockerCommandOutcome::TIMEOUT, 'timeout');
        $customer = $this->customer();
        $reservation = $this->stored($customer, $this->locker());

        $result = ($this->openReservationLocker)(new OpenReservationLockerCommand((int) $reservation->getId(), $customer));

        self::assertSame(LockerCommandOutcome::TIMEOUT, $result->command->outcome);
        self::assertSame(ReservationStatus::CONFIRMED, $reservation->getStatus());
        self::assertSame(LockerActionStatus::FAILED, $this->actions->actions[0]->getStatus());
    }

    public function testAnUnknownReservationIsNotFoundAndNotRecorded(): void
    {
        $this->expectException(ReservationNotFound::class);

        try {
            ($this->openReservationLocker)(new OpenReservationLockerCommand(42, $this->customer()));
        } finally {
            self::assertSame([], $this->actions->actions);
        }
    }

    public function testTheReservationOfAnotherCustomerIsNotFoundAndRecorded(): void
    {
        $reservation = $this->stored($this->customer(), $this->locker());
        $intruder = $this->customer();

        $this->assertRefused(ReservationNotFound::class, fn () => ($this->openReservationLocker)(
            new OpenReservationLockerCommand((int) $reservation->getId(), $intruder),
        ));
        self::assertSame($intruder, $this->actions->actions[0]->getRequestedByCustomer());
        self::assertSame($reservation, $this->actions->actions[0]->getReservation());
    }

    public function testAnUnpaidReservationIsRefused(): void
    {
        $customer = $this->customer();
        $reservation = $this->reservation($customer, $this->locker(), '-1 hour', '+1 hour');
        $this->reservations->add($reservation);

        $this->assertRefused(ReservationNotOpenable::class, fn () => ($this->openReservationLocker)(
            new OpenReservationLockerCommand((int) $reservation->getId(), $customer),
        ));
    }

    public function testOutsideTheWindowIsRefused(): void
    {
        $customer = $this->customer();
        $reservation = $this->stored($customer, $this->locker(), '+1 day', '+1 day 2 hours');

        $this->assertRefused(OutsideOpeningWindow::class, fn () => ($this->openReservationLocker)(
            new OpenReservationLockerCommand((int) $reservation->getId(), $customer),
        ));
    }

    public function testALockerStillInUseIsRefused(): void
    {
        $locker = $this->locker();
        $this->stored($this->customer(), $locker, '-3 hours', '-10 minutes')->start();
        $customer = $this->customer();
        $reservation = $this->stored($customer, $locker);

        $this->assertRefused(LockerStillOccupied::class, fn () => ($this->openReservationLocker)(
            new OpenReservationLockerCommand((int) $reservation->getId(), $customer),
        ));
    }

    public function testEveryRequestOfACustomerIsThrottled(): void
    {
        $customer = $this->customer();
        for ($i = 0; $i < 3; ++$i) {
            try {
                ($this->openReservationLocker)(new OpenReservationLockerCommand(42, $customer));
            } catch (ReservationNotFound) {
            }
        }

        $this->expectException(TooManyOpeningAttempts::class);
        ($this->openReservationLocker)(new OpenReservationLockerCommand(42, $customer));
    }

    public function testOnlyCommandsSentToTheLockerUseItsQuota(): void
    {
        $locker = $this->locker();
        $customer = $this->customer();
        $reservation = $this->stored($customer, $locker);
        // A refused attempt by someone else does not count for the locker.
        try {
            ($this->openReservationLocker)(new OpenReservationLockerCommand((int) $reservation->getId(), $this->customer()));
        } catch (ReservationNotFound) {
        }

        ($this->openReservationLocker)(new OpenReservationLockerCommand((int) $reservation->getId(), $customer));
        ($this->openReservationLocker)(new OpenReservationLockerCommand((int) $reservation->getId(), $customer));

        $this->expectException(TooManyOpeningAttempts::class);
        ($this->openReservationLocker)(new OpenReservationLockerCommand((int) $reservation->getId(), $customer));
    }

    /**
     * @param class-string<\Throwable> $expected
     */
    private function assertRefused(string $expected, callable $open): void
    {
        try {
            $open();
            self::fail('The opening must be refused.');
        } catch (\Throwable $e) {
            self::assertInstanceOf($expected, $e);
        }

        self::assertSame([], $this->gateway->openedLockers);
        self::assertCount(1, $this->actions->actions);
        self::assertSame(LockerActionStatus::REFUSED, $this->actions->actions[0]->getStatus());
        self::assertSame($e->getMessage(), $this->actions->actions[0]->getErrorMessage());
    }

    /**
     * A paid, CONFIRMED reservation.
     */
    private function stored(Customer $customer, Locker $locker, string $startsAt = '-1 hour', string $endsAt = '+1 hour'): Reservation
    {
        $reservation = $this->reservation($customer, $locker, $startsAt, $endsAt);
        $reservation->recordPayment('pi_'.spl_object_id($reservation), PaymentStatus::PENDING);
        $reservation->confirmPayment();

        return $this->reservations->add($reservation);
    }

    private function limiter(string $id, int $limit): RateLimiterFactory
    {
        return new RateLimiterFactory(
            ['id' => $id, 'policy' => 'fixed_window', 'limit' => $limit, 'interval' => '1 minute'],
            new InMemoryStorage(),
        );
    }
}
