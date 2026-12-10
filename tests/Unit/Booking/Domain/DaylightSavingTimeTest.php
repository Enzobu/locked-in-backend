<?php

namespace App\Tests\Unit\Booking\Domain;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationReminder;
use App\Booking\Domain\Exception\OutsideOpeningWindow;
use App\Booking\Domain\Service\LockerAccessPolicy;
use App\Booking\Domain\Service\ReservationPricingService;
use App\Booking\Domain\Service\ReservationReminderPolicy;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Tests\Double\BookingFixtures;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Durations, overtime, reminders and opening window around the changes of
 * time in Paris (#85). In 2026, summer time starts on March 29 (02:00 CET ->
 * 03:00 CEST, 01:00 UTC) and ends on October 25 (03:00 CEST -> 02:00 CET,
 * 01:00 UTC): the hour 02:00-03:00 does not exist in spring, and happens
 * twice in autumn. Every computation counts real minutes.
 */
#[CoversClass(ReservationPricingService::class)]
#[CoversClass(ReservationReminderPolicy::class)]
#[CoversClass(LockerAccessPolicy::class)]
#[CoversClass(Reservation::class)]
final class DaylightSavingTimeTest extends TestCase
{
    use BookingFixtures;

    private static function at(string $iso): \DateTimeImmutable
    {
        return new \DateTimeImmutable($iso);
    }

    public function testThePlannedAmountCountsTheRealHoursAcrossTheSpringChange(): void
    {
        // 01:00 -> 04:00 on the clock, but 02:00-03:00 is skipped: 2 hours.
        $amount = (new ReservationPricingService())->computePlannedAmountCents(
            $this->locker(1200),
            self::at('2026-03-29T01:00:00+01:00'),
            self::at('2026-03-29T04:00:00+02:00'),
        );

        self::assertSame(2400, $amount);
    }

    public function testThePlannedAmountCountsTheRealHoursAcrossTheAutumnChange(): void
    {
        // 01:30 -> 02:30 on the clock, but 02:00-03:00 happens twice: 2 hours.
        $amount = (new ReservationPricingService())->computePlannedAmountCents(
            $this->locker(1200),
            self::at('2026-10-25T01:30:00+02:00'),
            self::at('2026-10-25T02:30:00+01:00'),
        );

        self::assertSame(2400, $amount);
    }

    public function testTheOvertimeCountsTheRealMinutesAcrossTheSpringChange(): void
    {
        // Planned end 01:50 CET, closed at 03:10 CEST: 20 minutes late, not 80.
        $overtime = (new ReservationPricingService())->computeOvertime(
            $this->locker(1200),
            self::at('2026-03-29T01:50:00+01:00'),
            self::at('2026-03-29T03:10:00+02:00'),
        );

        self::assertSame(20, $overtime['overtimeMinutes']);
        self::assertSame(300, $overtime['overtimeAmountCents']);
    }

    public function testTheOvertimeCountsTheRealMinutesAcrossTheAutumnChange(): void
    {
        // Planned end 02:50 CEST, closed at 02:10 CET: 20 minutes late, not "-40".
        $overtime = (new ReservationPricingService())->computeOvertime(
            $this->locker(1200),
            self::at('2026-10-25T02:50:00+02:00'),
            self::at('2026-10-25T02:10:00+01:00'),
        );

        self::assertSame(20, $overtime['overtimeMinutes']);
    }

    public function testTheWindowOfAReservationIsKeptInUtc(): void
    {
        $reservation = $this->reservation($this->customer(), $this->locker(), '2026-10-25T02:30:00+02:00', '2026-10-25T02:30:00+01:00');

        self::assertSame('2026-10-25T00:30:00+00:00', $reservation->getStartsAt()?->format(\DATE_ATOM));
        self::assertSame('2026-10-25T01:30:00+00:00', $reservation->getEndsAt()?->format(\DATE_ATOM));

        $reservation->recordPayment('pi_1', PaymentStatus::SUCCEEDED);
        $reservation->confirmPayment();
        $reservation->extendUntil(self::at('2026-10-25T03:00:00+01:00'));
        self::assertSame('2026-10-25T02:00:00+00:00', $reservation->getEndsAt()?->format(\DATE_ATOM));

        $reservation->complete(self::at('2026-10-25T03:00:00+01:00'), 0, 0);
        self::assertSame('UTC', $reservation->getActualEndsAt()?->getTimezone()->getName());
    }

    public function testTheRemindersFollowTheSecondHalfPastTwoOfTheAutumnChange(): void
    {
        // Ends at the second 02:30 (CET), one hour after the first one (CEST).
        $reservation = $this->activeReservation('2026-10-25T00:30:00+02:00', '2026-10-25T02:30:00+01:00');
        $policy = new ReservationReminderPolicy();

        self::assertNull($policy->dueReminder($reservation, self::at('2026-10-25T02:20:00+02:00')), 'One hour and ten minutes before the end.');
        self::assertSame(ReservationReminder::ENDING_SOON, $policy->dueReminder($reservation, self::at('2026-10-25T02:15:00+01:00')));
        self::assertSame(ReservationReminder::ENDED, $policy->dueReminder($reservation, self::at('2026-10-25T02:30:00+01:00')));
        self::assertSame(ReservationReminder::OVERTIME, $policy->dueReminder($reservation, self::at('2026-10-25T01:35:00Z')));
    }

    public function testTheRemindersFollowTheSpringChange(): void
    {
        // Ends at 03:05 CEST, 10 minutes after 01:55 CET.
        $reservation = $this->activeReservation('2026-03-29T00:00:00+01:00', '2026-03-29T03:05:00+02:00');
        $policy = new ReservationReminderPolicy();

        self::assertSame(ReservationReminder::ENDING_SOON, $policy->dueReminder($reservation, self::at('2026-03-29T01:55:00+01:00')));
        self::assertSame(ReservationReminder::ENDED, $policy->dueReminder($reservation, self::at('2026-03-29T01:05:00Z')));
    }

    public function testTheLockerOpensFifteenRealMinutesBeforeTheStartAcrossTheSpringChange(): void
    {
        // Starts at 03:00 CEST (01:00 UTC): opens at 01:45 CET (00:45 UTC).
        $reservation = $this->reservation($this->customer(), $this->locker(), '2026-03-29T03:00:00+02:00', '2026-03-29T05:00:00+02:00');
        $reservation->recordPayment('pi_1', PaymentStatus::SUCCEEDED);
        $reservation->confirmPayment();
        $policy = new LockerAccessPolicy();

        $policy->assertCanOpen($reservation, self::at('2026-03-29T01:45:00+01:00'));

        try {
            $policy->assertCanOpen($reservation, self::at('2026-03-29T01:44:00+01:00'));
            self::fail('The locker cannot be opened more than 15 minutes before the start.');
        } catch (OutsideOpeningWindow $e) {
            self::assertStringContainsString('2026-03-29T00:45:00+00:00', $e->getMessage());
        }
    }

    private function activeReservation(string $startsAt, string $endsAt): Reservation
    {
        $reservation = $this->reservation($this->customer(), $this->locker(), $startsAt, $endsAt);
        $reservation->recordPayment('pi_1', PaymentStatus::SUCCEEDED);
        $reservation->confirmPayment();
        $reservation->start();

        return $reservation;
    }
}
