<?php

namespace App\Booking\Application;

use App\Booking\Domain\Exception\InvalidBookingWindow;
use App\Booking\Domain\Exception\LockerNotBookable;
use App\Booking\Domain\Exception\SlotAlreadyBooked;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Catalog\Domain\Entity\Locker;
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

    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
    ) {
    }

    /**
     * @throws InvalidBookingWindow on an invalid window (wrong order, duration out of the bay bounds)
     * @throws LockerNotBookable    when the locker is out of order or offline
     * @throws SlotAlreadyBooked    when another reservation holds an overlapping slot
     */
    public function assertBookable(
        Locker $locker,
        \DateTimeImmutable $startsAt,
        \DateTimeImmutable $endsAt,
        ?int $excludeReservationId = null,
    ): void {
        if ($endsAt <= $startsAt) {
            throw InvalidBookingWindow::endBeforeStart();
        }

        if (in_array($locker->getStatus(), self::UNBOOKABLE_STATUSES, true)) {
            throw LockerNotBookable::because($locker);
        }

        $this->assertDurationWithinBayBounds($locker, $startsAt, $endsAt);

        if ($this->reservations->findOverlapping($locker, $startsAt, $endsAt, $excludeReservationId) !== []) {
            throw new SlotAlreadyBooked();
        }
    }

    private function assertDurationWithinBayBounds(Locker $locker, \DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt): void
    {
        $durationMinutes = intdiv($endsAt->getTimestamp() - $startsAt->getTimestamp(), 60);
        $bay = $locker->getLockerBay();

        $min = $bay?->getMinDuration();
        if ($min !== null && $durationMinutes < $min) {
            throw InvalidBookingWindow::tooShort($min);
        }

        $max = $bay?->getMaxDuration();
        if ($max !== null && $durationMinutes > $max) {
            throw InvalidBookingWindow::tooLong($max);
        }
    }
}
