<?php

namespace App\Booking\Domain\Repository;

use App\Catalog\Domain\Entity\Locker;

/**
 * Access to the lockers being booked.
 */
interface LockerLookupInterface
{
    public function findLocker(int $id): ?Locker;

    /**
     * Takes a write lock on the locker so concurrent bookings of the same
     * locker are serialised. Must be called inside a transaction.
     */
    public function lockForBooking(Locker $locker): void;

    /**
     * Lockers that can replace this one (#99): same bay, same
     * specification, in service (neither out of order nor offline), lowest
     * number first. The locker itself is excluded.
     *
     * @return list<Locker>
     */
    public function findReplacementCandidates(Locker $locker): array;
}
