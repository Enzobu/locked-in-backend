<?php

namespace App\Booking\Application;

use App\Booking\Domain\Exception\InvalidBookingWindow;
use App\Booking\Domain\Exception\LockerNotBookable;
use App\Booking\Domain\Exception\SlotAlreadyBooked;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Enum\LockerStatus;

/**
 * Centralises the business rules that decide whether a locker can be booked
 * for a given time window. Used by every reservation creation path so the
 * rules cannot be bypassed. Call it while holding the locker lock
 * (LockerLookupInterface::lockForBooking) so the check and the write are atomic.
 */
final class ReservationAvailabilityChecker
{
    /**
     * Locker statuses that forbid any booking regardless of the time window.
     */
    private const UNBOOKABLE_STATUSES = [
        LockerStatus::OUT_OF_ORDER,
        LockerStatus::OFFLINE,
    ];

    /**
     * A slot may start this many minutes in the past: "book now" from the app,
     * request latency and clock drift between the phone and the server.
     */
    public const PAST_START_TOLERANCE_MINUTES = 5;

    /**
     * How far ahead a slot can be booked.
     */
    public const MAX_ADVANCE_DAYS = 90;

    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
    ) {
    }

    /**
     * @throws InvalidBookingWindow on an invalid window (wrong order, start in the past or too far
     *                              ahead, duration out of the bay bounds)
     * @throws LockerNotBookable    when the locker is out of order or offline
     * @throws SlotAlreadyBooked    when another reservation holds an overlapping slot
     */
    public function assertBookable(
        Locker $locker,
        \DateTimeImmutable $startsAt,
        \DateTimeImmutable $endsAt,
        \DateTimeImmutable $now,
        ?int $excludeReservationId = null,
    ): void {
        $this->assertValidWindow($startsAt, $endsAt, $now);

        if (!self::isInService($locker)) {
            throw LockerNotBookable::because($locker);
        }

        $this->assertDurationWithinBayBounds($locker, $startsAt, $endsAt);

        if ($this->reservations->findOverlapping($locker, $startsAt, $endsAt, $excludeReservationId) !== []) {
            throw new SlotAlreadyBooked();
        }
    }

    /**
     * The rules on the window alone, whatever the locker: end after start,
     * start not in the past nor too far ahead. Also used by the availability
     * search (#94).
     *
     * @throws InvalidBookingWindow
     */
    public function assertValidWindow(\DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt, \DateTimeImmutable $now): void
    {
        if ($endsAt <= $startsAt) {
            throw InvalidBookingWindow::endBeforeStart();
        }

        if ($startsAt < $now->modify(sprintf('-%d minutes', self::PAST_START_TOLERANCE_MINUTES))) {
            throw InvalidBookingWindow::startsInThePast();
        }

        if ($startsAt > $now->modify(sprintf('+%d days', self::MAX_ADVANCE_DAYS))) {
            throw InvalidBookingWindow::tooFarAhead(self::MAX_ADVANCE_DAYS);
        }
    }

    /**
     * Locker statuses that forbid any booking.
     *
     * @return list<LockerStatus>
     */
    public static function unbookableStatuses(): array
    {
        return self::UNBOOKABLE_STATUSES;
    }

    public static function isInService(Locker $locker): bool
    {
        return !in_array($locker->getStatus(), self::UNBOOKABLE_STATUSES, true);
    }

    private function assertDurationWithinBayBounds(Locker $locker, \DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt): void
    {
        $durationMinutes = LockerBay::durationMinutes($startsAt, $endsAt);
        $bay = $locker->getLockerBay();
        if ($bay === null || $bay->acceptsDuration($durationMinutes)) {
            return;
        }

        $min = $bay->getMinDuration();
        if ($min !== null && $durationMinutes < $min) {
            throw InvalidBookingWindow::tooShort($min);
        }

        throw InvalidBookingWindow::tooLong((int) $bay->getMaxDuration());
    }
}
