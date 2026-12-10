<?php

namespace App\Booking\Application\ResolveIncident;

use App\Booking\Domain\Enum\IncidentResolution;
use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\User;

final readonly class ResolveIncidentCommand
{
    public function __construct(
        public User $operator,
        public IncidentResolution $resolution,
        public ?string $note = null,
        // REFUNDED: amount to refund, null for everything left.
        public ?int $refundAmountCents = null,
        // REASSIGNED: the new locker, null to pick a free one of the same bay and size.
        public ?Locker $locker = null,
        // EXTENDED: free extra time, in minutes.
        public ?int $extensionMinutes = null,
    ) {
    }
}
