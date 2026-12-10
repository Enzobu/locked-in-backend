<?php

namespace App\Booking\Application\AcknowledgeIncident;

use App\Booking\Application\Audit\Actor;
use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Enum\ReservationAuditAction;
use App\Booking\Domain\Exception\IncidentAlreadyResolved;
use App\Booking\Domain\Repository\IncidentRepositoryInterface;
use App\Booking\Domain\Repository\ReservationAuditTrailInterface;
use App\Identity\Domain\Entity\User;

/**
 * The support takes an incident in charge (#99), so the other operators
 * know someone handles it. Idempotent.
 */
final class AcknowledgeIncident
{
    public function __construct(
        private readonly IncidentRepositoryInterface $incidents,
        private readonly ReservationAuditTrailInterface $auditTrail,
    ) {
    }

    /**
     * @throws IncidentAlreadyResolved
     */
    public function __invoke(Incident $incident, User $operator): Incident
    {
        $now = new \DateTimeImmutable();
        if ($incident->acknowledge($operator, $now)) {
            $this->incidents->save($incident);
            $this->auditTrail->add(Actor::backOffice($operator)->entry($incident->getReservation(), ReservationAuditAction::INCIDENT_ACKNOWLEDGED, null, [
                'incidentId' => $incident->getId(),
            ], $now));
        }

        return $incident;
    }
}
