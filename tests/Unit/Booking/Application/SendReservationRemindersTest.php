<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\SendReservationReminders\SendReservationReminders;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationReminder;
use App\Booking\Domain\Service\ReservationReminderPolicy;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Tests\Double\Booking\RecordingNotifications;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryReservationRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SendReservationReminders::class)]
#[CoversClass(ReservationReminderPolicy::class)]
final class SendReservationRemindersTest extends TestCase
{
    use BookingFixtures;

    private InMemoryReservationRepository $reservations;
    private RecordingNotifications $notifications;
    private SendReservationReminders $sendReminders;
    private \DateTimeImmutable $endsAt;

    protected function setUp(): void
    {
        $this->reservations = new InMemoryReservationRepository();
        $this->notifications = new RecordingNotifications();
        $this->sendReminders = new SendReservationReminders($this->reservations, new ReservationReminderPolicy(), $this->notifications->notifier);
        $this->endsAt = new \DateTimeImmutable('2026-12-10 18:00:00');
    }

    private function activeReservation(bool $opened = true): Reservation
    {
        $reservation = $this->reservation($this->customer(), $this->locker(), '2026-12-10 16:00:00', '2026-12-10 18:00:00');
        $reservation->recordPayment('pi_1', PaymentStatus::SUCCEEDED);
        $reservation->confirmPayment();
        if ($opened) {
            $reservation->start();
        }

        return $this->reservations->add($reservation);
    }

    private function runAt(string $modifier): int
    {
        return ($this->sendReminders)($this->endsAt->modify($modifier));
    }

    public function testNothingIsSentBeforeTheReminderWindow(): void
    {
        $this->activeReservation();

        self::assertSame(0, $this->runAt('-16 minutes'));
        self::assertSame([], $this->notifications->push->types());
    }

    public function testTheRemindersAreSentOnceEachInOrder(): void
    {
        $reservation = $this->activeReservation();

        self::assertSame(1, $this->runAt('-15 minutes'));
        self::assertSame(0, $this->runAt('-10 minutes'));
        self::assertSame(ReservationReminder::ENDING_SOON, $reservation->getLastReminder());
        self::assertSame(1, $this->runAt('+0 minutes'));
        self::assertSame(0, $this->runAt('+4 minutes'));
        self::assertSame(1, $this->runAt('+5 minutes'));
        self::assertSame(0, $this->runAt('+1 hour'));

        self::assertSame(['ending_soon', 'ended', 'overtime'], $this->notifications->push->types());
        // Only the reminder before the end is also sent by email.
        self::assertSame(['reservation_ending_soon'], $this->notifications->mailer->types());
        self::assertSame(ReservationReminder::OVERTIME, $reservation->getLastReminder());
        self::assertGreaterThanOrEqual(3, $this->reservations->saveCount);
    }

    public function testMissedRemindersAreSkippedForTheLatestDueOne(): void
    {
        $this->activeReservation();

        self::assertSame(1, $this->runAt('+20 minutes'));

        self::assertSame(['overtime'], $this->notifications->push->types());
        self::assertSame([], $this->notifications->mailer->types());
    }

    public function testAReservationNeverOpenedGetsNoReminder(): void
    {
        $this->activeReservation(opened: false);

        self::assertSame(0, $this->runAt('+10 minutes'));
        self::assertSame([], $this->notifications->push->types());
    }

    public function testAClosedReservationGetsNoMoreReminders(): void
    {
        $reservation = $this->activeReservation();
        $this->runAt('-15 minutes');
        $reservation->complete($this->endsAt, 0, 0);

        self::assertSame(0, $this->runAt('+10 minutes'));
        self::assertSame(['ending_soon'], $this->notifications->push->types());
    }

    public function testAnAnonymizedCustomerIsNotNotifiedButTheReminderIsRecorded(): void
    {
        $reservation = $this->activeReservation();
        $reservation->getCustomer()?->anonymize(new \DateTimeImmutable());

        $this->runAt('-15 minutes');

        self::assertSame([], $this->notifications->push->types());
        self::assertSame([], $this->notifications->mailer->types());
        self::assertSame(ReservationReminder::ENDING_SOON, $reservation->getLastReminder());
    }
}
