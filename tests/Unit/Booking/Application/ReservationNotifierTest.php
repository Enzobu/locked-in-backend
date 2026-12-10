<?php

namespace App\Tests\Unit\Booking\Application;

use App\Booking\Application\Notification\ReservationNotifier;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationReminder;
use App\Tests\Double\Booking\RecordingNotifications;
use App\Tests\Double\BookingFixtures;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReservationNotifier::class)]
final class ReservationNotifierTest extends TestCase
{
    use BookingFixtures;

    private RecordingNotifications $notifications;

    protected function setUp(): void
    {
        $this->notifications = new RecordingNotifications();
    }

    private function reservationOfACustomer(): Reservation
    {
        return $this->reservation($this->customer(), $this->locker(), '+1 day', '+1 day 2 hours');
    }

    public function testEachEventGoesToItsChannels(): void
    {
        $reservation = $this->reservationOfACustomer();
        $notifier = $this->notifications->notifier;

        $notifier->reservationConfirmed($reservation);
        $notifier->reservationCancelled($reservation);
        $notifier->reminder($reservation, ReservationReminder::ENDING_SOON);
        $notifier->reminder($reservation, ReservationReminder::ENDED);
        $notifier->reminder($reservation, ReservationReminder::OVERTIME);
        $notifier->latePaymentRefunded($reservation);

        self::assertSame(
            ['reservation_confirmed', 'reservation_cancelled', 'reservation_ending_soon', 'late_payment_refunded'],
            $this->notifications->mailer->types(),
        );
        self::assertSame(['confirmed', 'cancelled', 'ending_soon', 'ended', 'overtime'], $this->notifications->push->types());
    }

    public function testTheOvertimeEmailIsOnlySentWhenThereIsAnOvertime(): void
    {
        $reservation = $this->reservationOfACustomer();
        $reservation->confirmPayment();
        $this->notifications->notifier->overtimeCharged($reservation);
        self::assertSame([], $this->notifications->mailer->types());

        $reservation->complete(new \DateTimeImmutable('+1 day 3 hours'), 60, 900);
        $this->notifications->notifier->overtimeCharged($reservation);
        self::assertSame(['overtime_charged'], $this->notifications->mailer->types());
    }

    public function testAnAnonymizedCustomerIsNeverNotified(): void
    {
        $reservation = $this->reservationOfACustomer();
        $reservation->getCustomer()?->anonymize(new \DateTimeImmutable());

        $this->notifications->notifier->reservationCancelled($reservation);

        self::assertSame([], $this->notifications->mailer->types());
        self::assertSame([], $this->notifications->push->types());
    }

    public function testAFailingChannelDoesNotStopTheOthers(): void
    {
        $this->notifications->mailer->fail = true;

        $this->notifications->notifier->reservationConfirmed($this->reservationOfACustomer());

        self::assertSame(['confirmed'], $this->notifications->push->types());
    }
}
