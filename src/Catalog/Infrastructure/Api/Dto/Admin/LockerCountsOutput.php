<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Device\Domain\Enum\DoorState;

/**
 * Number of lockers of a bay, in total and per status, and number of open
 * doors (#89).
 */
final class LockerCountsOutput
{
    public function __construct(
        public readonly int $total = 0,
        public readonly int $available = 0,
        public readonly int $reserved = 0,
        public readonly int $occupied = 0,
        public readonly int $outOfOrder = 0,
        public readonly int $offline = 0,
        public readonly int $openDoors = 0,
    ) {
    }

    /**
     * @param iterable<Locker> $lockers
     */
    public static function fromLockers(iterable $lockers): self
    {
        $counts = array_fill_keys(array_map(static fn (LockerStatus $s) => $s->value, LockerStatus::cases()), 0);
        $total = 0;
        $openDoors = 0;
        foreach ($lockers as $locker) {
            ++$counts[$locker->getStatus()->value];
            ++$total;
            if ($locker->getDoorState() === DoorState::OPEN) {
                ++$openDoors;
            }
        }

        return new self(
            total: $total,
            available: $counts[LockerStatus::AVAILABLE->value],
            reserved: $counts[LockerStatus::RESERVED->value],
            occupied: $counts[LockerStatus::OCCUPIED->value],
            outOfOrder: $counts[LockerStatus::OUT_OF_ORDER->value],
            offline: $counts[LockerStatus::OFFLINE->value],
            openDoors: $openDoors,
        );
    }
}
