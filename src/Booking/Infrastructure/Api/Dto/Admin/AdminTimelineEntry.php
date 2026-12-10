<?php

namespace App\Booking\Infrastructure\Api\Dto\Admin;

/**
 * One line of the chronology of a reservation (#88).
 *
 * source: reservation (lifecycle dates), audit (action of the back office or
 * the customer, with who and why), locker (opening attempt, #58) or incident
 * (#99).
 */
final class AdminTimelineEntry
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        public readonly \DateTimeImmutable $at,
        public readonly string $source,
        public readonly string $event,
        // back_office, customer, or null for the platform.
        public readonly ?string $actorType = null,
        public readonly ?string $actorEmail = null,
        public readonly ?string $reason = null,
        public readonly array $details = [],
    ) {
    }
}
