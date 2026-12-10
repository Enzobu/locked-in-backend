<?php

namespace App\Tests\Unit\Booking\Domain;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Exception\OutsideOpeningWindow;
use App\Booking\Domain\Exception\ReservationNotOpenable;
use App\Booking\Domain\Service\LockerAccessPolicy;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Tests\Double\BookingFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LockerAccessPolicyTest extends TestCase
{
    use BookingFixtures;

    private const STARTS_AT = '2026-12-10 10:00';
    private const ENDS_AT = '2026-12-10 12:00';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function openable(): iterable
    {
        yield 'confirmed, 15 minutes before the start' => ['confirmed', '2026-12-10 09:45'];
        yield 'confirmed, during the slot' => ['confirmed', '2026-12-10 11:00'];
        yield 'confirmed, at the end' => ['confirmed', '2026-12-10 12:00'];
        yield 'active, during the slot' => ['active', '2026-12-10 11:00'];
        yield 'active, in overtime' => ['active', '2026-12-11 08:00'];
    }

    #[DataProvider('openable')]
    public function testOpenable(string $state, string $now): void
    {
        $reservation = $this->reservationIn($state);

        (new LockerAccessPolicy())->assertCanOpen($reservation, new \DateTimeImmutable($now));

        $this->addToAssertionCount(1);
    }

    /**
     * @return iterable<string, array{string, string, class-string<\Throwable>}>
     */
    public static function refused(): iterable
    {
        yield 'pending' => ['pending', '2026-12-10 11:00', ReservationNotOpenable::class];
        yield 'confirmed without a payment id' => ['unpaid_confirmed', '2026-12-10 11:00', ReservationNotOpenable::class];
        yield 'cancelled' => ['cancelled', '2026-12-10 11:00', ReservationNotOpenable::class];
        yield 'completed' => ['completed', '2026-12-10 11:00', ReservationNotOpenable::class];
        yield 'expired' => ['expired', '2026-12-10 11:00', ReservationNotOpenable::class];
        yield 'confirmed, 16 minutes before the start' => ['confirmed', '2026-12-10 09:44', OutsideOpeningWindow::class];
        yield 'active, 16 minutes before the start' => ['active', '2026-12-10 09:44', OutsideOpeningWindow::class];
        yield 'confirmed, after the end' => ['confirmed', '2026-12-10 12:01', OutsideOpeningWindow::class];
    }

    /**
     * @param class-string<\Throwable> $expected
     */
    #[DataProvider('refused')]
    public function testRefused(string $state, string $now, string $expected): void
    {
        $reservation = $this->reservationIn($state);

        $this->expectException($expected);
        (new LockerAccessPolicy())->assertCanOpen($reservation, new \DateTimeImmutable($now));
    }

    private function reservationIn(string $state): Reservation
    {
        $reservation = $this->reservation($this->customer(), $this->locker(), self::STARTS_AT, self::ENDS_AT);

        if ($state === 'unpaid_confirmed') {
            $reservation->confirmPayment();
        } elseif ($state !== 'pending' && $state !== 'expired') {
            $reservation->recordPayment('pi_1', PaymentStatus::PENDING);
            $reservation->confirmPayment();
        }

        match ($state) {
            'active' => $reservation->start(),
            'cancelled' => $reservation->cancel(new \DateTimeImmutable(self::STARTS_AT)),
            'completed' => $reservation->complete(new \DateTimeImmutable(self::ENDS_AT), 0, 0),
            'expired' => $reservation->expire(),
            default => null,
        };

        return $reservation;
    }
}
