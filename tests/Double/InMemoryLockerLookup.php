<?php

namespace App\Tests\Double;

use App\Booking\Domain\Repository\LockerLookupInterface;
use App\Booking\Application\ReservationAvailabilityChecker;
use App\Catalog\Domain\Entity\Locker;

final class InMemoryLockerLookup implements LockerLookupInterface
{
    /** @var array<int, Locker> */
    public array $lockers = [];

    /** @var list<Locker> */
    public array $locked = [];

    public function add(int $id, Locker $locker): Locker
    {
        (new \ReflectionProperty(Locker::class, 'id'))->setValue($locker, $id);
        $this->lockers[$id] = $locker;

        return $locker;
    }

    public function findLocker(int $id): ?Locker
    {
        return $this->lockers[$id] ?? null;
    }

    public function lockForBooking(Locker $locker): void
    {
        $this->locked[] = $locker;
    }

    public function findReplacementCandidates(Locker $locker): array
    {
        $candidates = array_filter(
            $this->lockers,
            static fn (Locker $candidate) => $candidate !== $locker
                && $candidate->getLockerBay() === $locker->getLockerBay()
                && $candidate->getSpecification() === $locker->getSpecification()
                && ReservationAvailabilityChecker::isInService($candidate),
        );
        usort($candidates, static fn (Locker $a, Locker $b) => [$a->getNumber(), $a->getId()] <=> [$b->getNumber(), $b->getId()]);

        return $candidates;
    }
}
