<?php

namespace App\Booking\Domain\Repository;

/**
 * Bulk read of the slots held on many lockers at once (#94), with the same
 * overlap rule as ReservationRepositoryInterface::findOverlapping(): a
 * reservation PENDING, CONFIRMED or ACTIVE whose window overlaps.
 */
interface HeldSlotsInterface
{
    /**
     * Ids of the lockers holding a slot that overlaps the window, each id once.
     *
     * @param list<int>|null $lockerIds only these lockers; null for every locker
     *
     * @return list<int>
     */
    public function lockerIdsHoldingSlot(\DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt, ?array $lockerIds = null): array;
}
