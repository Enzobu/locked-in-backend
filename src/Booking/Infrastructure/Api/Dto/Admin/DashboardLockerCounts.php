<?php

namespace App\Booking\Infrastructure\Api\Dto\Admin;

use App\Catalog\Domain\Enum\LockerStatus;

final class DashboardLockerCounts
{
    public function __construct(
        public readonly int $total,
        public readonly int $available,
        public readonly int $reserved,
        public readonly int $occupied,
        public readonly int $outOfOrder,
        public readonly int $offline,
    ) {
    }

    /**
     * @param array<string, int> $byStatus
     */
    public static function fromCounts(array $byStatus): self
    {
        return new self(
            total: array_sum($byStatus),
            available: $byStatus[LockerStatus::AVAILABLE->value] ?? 0,
            reserved: $byStatus[LockerStatus::RESERVED->value] ?? 0,
            occupied: $byStatus[LockerStatus::OCCUPIED->value] ?? 0,
            outOfOrder: $byStatus[LockerStatus::OUT_OF_ORDER->value] ?? 0,
            offline: $byStatus[LockerStatus::OFFLINE->value] ?? 0,
        );
    }

    /**
     * Share of reserved or occupied lockers, in percent, rounded.
     */
    public function occupancyRate(): int
    {
        return $this->total > 0 ? (int) round(($this->occupied + $this->reserved) / $this->total * 100) : 0;
    }
}
