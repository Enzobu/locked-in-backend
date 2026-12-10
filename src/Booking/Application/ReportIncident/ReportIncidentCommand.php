<?php

namespace App\Booking\Application\ReportIncident;

use App\Booking\Domain\Enum\IncidentType;
use App\Identity\Domain\Entity\Customer;

final readonly class ReportIncidentCommand
{
    public function __construct(
        public int $reservationId,
        public Customer $customer,
        public IncidentType $type,
        public ?string $description = null,
    ) {
    }
}
