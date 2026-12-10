<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\ExpireStaleReservations\ExpireStaleReservations;
use App\Booking\Application\LockerStateService;
use App\Booking\Application\PendingPaymentCanceller;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Tests\Double\Booking\RecordingNotifications;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Double\InMemoryReservationRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(ExpireStaleReservations::class)]
#[CoversClass(PendingPaymentCanceller::class)]
final class ExpireStaleReservationsTest extends TestCase
{
    use BookingFixtures;

    private InMemoryReservationRepository $reservations;
    private InMemoryPaymentGateway $gateway;
    private RecordingNotifications $notifications;

    protected function setUp(): void
    {
        $this->notifications = new RecordingNotifications();
        $this->reservations = new InMemoryReservationRepository();
        $this->gateway = new InMemoryPaymentGateway();
    }

    private function expire(string $createdBefore = '+1 minute'): int
    {
        return (new ExpireStaleReservations(
            $this->reservations,
            new LockerStateService($this->reservations),
            new PendingPaymentCanceller($this->gateway, new NullLogger()),
            $this->notifications->notifier,
        ))(new \DateTimeImmutable($createdBefore));
    }

    private function pendingWithPayment(): Reservation
    {
        $reservation = $this->reservation($this->customer(), $this->locker(), '+1 day', '+1 day 2 hours');
        $reservation->recordPayment('pi_pending', PaymentStatus::REQUIRES_PAYMENT_METHOD);

        return $this->reservations->add($reservation);
    }

    public function testExpiresStalePendingReservationsOnly(): void
    {
        $customer = $this->customer();
        $locker = $this->locker()->setStatus(LockerStatus::RESERVED);

        $pending = $this->reservations->add($this->reservation($customer, $locker, '+1 day', '+1 day 2 hours'));
        $confirmed = $this->reservation($customer, $locker, '+2 days', '+2 days 2 hours');
        $confirmed->confirmPayment();
        $this->reservations->add($confirmed);

        self::assertSame(1, $this->expire());
        self::assertSame(ReservationStatus::EXPIRED, $pending->getStatus());
        self::assertSame(ReservationStatus::CONFIRMED, $confirmed->getStatus());
        // The confirmed reservation still reserves the locker.
        self::assertSame(LockerStatus::RESERVED, $locker->getStatus());
    }

    public function testFreshPendingReservationsAreKept(): void
    {
        $pending = $this->reservations->add($this->reservation($this->customer(), $this->locker(), '+1 day', '+1 day 2 hours'));

        self::assertSame(0, $this->expire('-1 hour'));
        self::assertSame(ReservationStatus::PENDING, $pending->getStatus());
    }

    public function testThePaymentIsCancelledAtTheProvider(): void
    {
        $pending = $this->pendingWithPayment();

        self::assertSame(1, $this->expire());
        self::assertSame(['pi_pending'], $this->gateway->callsTo('cancelPayment'));
        self::assertSame(ReservationStatus::EXPIRED, $pending->getStatus());
    }

    public function testAPaymentThatSucceededMeanwhileConfirmsTheReservation(): void
    {
        $pending = $this->pendingWithPayment();
        $this->gateway->uncancellableStatus = PaymentStatus::SUCCEEDED;

        self::assertSame(0, $this->expire());
        self::assertSame(ReservationStatus::CONFIRMED, $pending->getStatus());
        self::assertSame(PaymentStatus::SUCCEEDED, $pending->getPaymentStatus());
        self::assertSame(LockerStatus::RESERVED, $pending->getLocker()?->getStatus());
        self::assertSame(['reservation_confirmed'], $this->notifications->mailer->types());
    }

    public function testAPaymentBeingProcessedKeepsTheReservationPending(): void
    {
        $pending = $this->pendingWithPayment();
        $this->gateway->uncancellableStatus = PaymentStatus::PROCESSING;

        self::assertSame(0, $this->expire());
        self::assertSame(ReservationStatus::PENDING, $pending->getStatus());
    }

    public function testAnUnreachableProviderKeepsTheReservationPendingUntilTheNextRun(): void
    {
        $pending = $this->pendingWithPayment();
        $this->gateway->failing = true;

        self::assertSame(0, $this->expire());
        self::assertSame(ReservationStatus::PENDING, $pending->getStatus());
    }
}
