<?php

namespace App\Booking\Infrastructure\Api\Dto;

use App\Booking\Application\ReportIncident\ReportIncidentCommand;
use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Enum\IncidentType;
use App\Identity\Domain\Entity\Customer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * POST /api/reservations/{id}/incidents (#99).
 */
final class ReportIncidentInput
{
    #[Assert\NotNull]
    public ?IncidentType $type = null;

    #[Assert\Length(max: Incident::DESCRIPTION_MAX_LENGTH)]
    public ?string $description = null;

    public function toCommand(int $reservationId, Customer $customer): ReportIncidentCommand
    {
        return new ReportIncidentCommand($reservationId, $customer, $this->type ?? IncidentType::OTHER, $this->description);
    }
}
