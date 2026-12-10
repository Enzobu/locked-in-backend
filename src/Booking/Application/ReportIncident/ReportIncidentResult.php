<?php

namespace App\Booking\Application\ReportIncident;

use App\Booking\Domain\Entity\Incident;

final readonly class ReportIncidentResult
{
    public function __construct(
        public Incident $incident,
        // False when the same problem was already reported and is not resolved yet.
        public bool $created,
    ) {
    }
}
