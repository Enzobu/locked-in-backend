<?php

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Catalog\Domain\Enum\LockerUnavailability;
use App\Catalog\Domain\Exception\InvalidAvailabilityWindow;

/**
 * Availability of the lockers over a time window (#94). Catalog lists the
 * offer, Booking owns the reservations and the booking rules (#73): this port
 * lets Catalog read them without duplicating them. Implemented by Booking
 * (Booking\Application\CatalogLockerAvailability), with the same rules as a
 * reservation (ReservationAvailabilityChecker), but without taking any lock:
 * the answer is a snapshot, the booking itself checks again.
 */
interface LockerAvailabilityInterface
{
    /**
     * Rejects a window no locker could be booked for: end before start, start
     * in the past or too far ahead.
     *
     * @throws InvalidAvailabilityWindow
     */
    public function assertSearchableWindow(\DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt, \DateTimeImmutable $now): void;

    /**
     * Locker statuses that forbid any booking.
     *
     * @return list<LockerStatus>
     */
    public function unbookableStatuses(): array;

    /**
     * Ids of the lockers that hold a slot overlapping the window (a reservation
     * pending payment, confirmed or in use). At most one id per locker.
     *
     * @return list<int>
     */
    public function lockersHoldingSlot(\DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt): array;

    /**
     * Why each locker cannot be booked over the window, null when it can.
     * Call assertSearchableWindow() first.
     *
     * @param list<Locker> $lockers
     *
     * @return array<int, ?LockerUnavailability> keyed by locker id
     */
    public function unavailabilityOf(array $lockers, \DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt): array;
}
