<?php

namespace App\Catalog\Infrastructure\Doctrine\Search;

/**
 * Criteria of the locker bay search (#94), already validated. The lockers
 * counted for a bay are the ones matching the size and recharge filters; a
 * locker is "available" when it is in service, holds no slot over the window
 * and, for an explicit window, its bay accepts the duration.
 */
final readonly class LockerBaySearch
{
    /**
     * @param list<int>    $heldLockerIds      lockers holding a slot over the window (Booking)
     * @param list<string> $unbookableStatuses locker statuses that forbid any booking (Booking)
     * @param ?int         $durationMinutes    duration of an explicit window, null when the
     *                                         search is about "now" (no duration to check)
     */
    public function __construct(
        public array $heldLockerIds,
        public array $unbookableStatuses,
        public ?int $durationMinutes = null,
        public ?int $lockerBayId = null,
        public ?string $text = null,
        public ?string $city = null,
        public ?GeoCircle $near = null,
        public ?int $specificationId = null,
        public ?bool $rechargeable = null,
        public bool $onlyAvailable = false,
        public bool $includeBaysWithoutLocker = false,
    ) {
    }
}
