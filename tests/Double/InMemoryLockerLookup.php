<?php

namespace App\Tests\Double;

use App\Booking\Domain\Repository\LockerLookupInterface;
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
}
