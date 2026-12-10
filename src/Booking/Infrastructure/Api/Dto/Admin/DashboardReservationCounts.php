<?php

namespace App\Booking\Infrastructure\Api\Dto\Admin;

use App\Booking\Domain\Enum\ReservationStatus;

final class DashboardReservationCounts
{
    public function __construct(
        public readonly int $total,
        public readonly int $active,
        public readonly int $confirmed,
    ) {
    }

    /**
     * @param array<string, int> $byStatus
     */
    public static function fromCounts(array $byStatus): self
    {
        return new self(
            total: array_sum($byStatus),
            active: $byStatus[ReservationStatus::ACTIVE->value] ?? 0,
            confirmed: $byStatus[ReservationStatus::CONFIRMED->value] ?? 0,
        );
    }
}
