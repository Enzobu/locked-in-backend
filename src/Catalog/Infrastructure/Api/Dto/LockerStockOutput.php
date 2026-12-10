<?php

namespace App\Catalog\Infrastructure\Api\Dto;

/**
 * Lockers of a bay, or of one size in a bay (#94): how many match the search,
 * how many can be booked over the requested window (now when none is given),
 * and their hourly price range in cents.
 */
final class LockerStockOutput
{
    public function __construct(
        public readonly int $total,
        public readonly int $available,
        public readonly ?int $minPriceCents,
        public readonly ?int $maxPriceCents,
    ) {
    }
}
