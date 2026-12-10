<?php

namespace App\Booking\Application\ApplyIncidentFallback;

use App\Identity\Domain\Entity\Customer;

final readonly class ApplyIncidentFallbackCommand
{
    // Move the reservation to another free locker of the bay.
    public const REASSIGN = 'reassign';
    // Cancel the reservation with a full refund.
    public const REFUND = 'refund';

    public const ACTIONS = [self::REASSIGN, self::REFUND];

    public function __construct(
        public int $incidentId,
        public Customer $customer,
        public string $action,
    ) {
    }
}
