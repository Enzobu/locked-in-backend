<?php

namespace App\Booking\Application\ApplyIncidentFallback;

use App\Booking\Application\Audit\Actor;
use App\Booking\Application\CancelReservation\CancellationRefund;
use App\Booking\Application\CancelReservation\ReservationCanceller;
use App\Booking\Application\Incident\IncidentFallbackPolicy;
use App\Booking\Application\Incident\LockerReassigner;
use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Enum\IncidentResolution;
use App\Booking\Domain\Enum\ReservationAuditAction;
use App\Booking\Domain\Exception\FallbackNotAvailable;
use App\Booking\Domain\Exception\IncidentAlreadyResolved;
use App\Booking\Domain\Exception\IncidentNotFound;
use App\Booking\Domain\Repository\IncidentRepositoryInterface;
use App\Booking\Domain\Repository\ReservationAuditTrailInterface;
use App\Payment\Domain\Enum\RefundStatus;

/**
 * Self-service fallback when the locker does not open (#99), without
 * waiting for the support, once the platform confirms the failure
 * (IncidentFallbackPolicy):
 *
 * - reassign: the reservation moves to another free locker of the same bay
 *   and size, for the same window and price;
 * - refund: the reservation is cancelled and fully refunded, even after its
 *   start (the cancellation policy does not apply: the locker failed).
 *
 * Retrying is simply opening again (POST /api/reservations/{id}/open).
 * The incident is resolved; the customer is the actor in the audit trail.
 */
final class ApplyIncidentFallback
{
    public function __construct(
        private readonly IncidentRepositoryInterface $incidents,
        private readonly IncidentFallbackPolicy $policy,
        private readonly LockerReassigner $reassigner,
        private readonly ReservationCanceller $canceller,
        private readonly ReservationAuditTrailInterface $auditTrail,
    ) {
    }

    /**
     * @throws IncidentNotFound        when the incident does not exist or belongs to another customer
     * @throws IncidentAlreadyResolved
     * @throws FallbackNotAvailable
     */
    public function __invoke(ApplyIncidentFallbackCommand $command): Incident
    {
        $incident = $this->incidents->findById($command->incidentId);
        if ($incident === null || !$incident->getReservation()->isOwnedBy($command->customer)) {
            throw new IncidentNotFound($command->incidentId);
        }

        $incident->assertUnresolved();
        $now = new \DateTimeImmutable();
        $this->policy->assertAvailable($incident, $now);

        $actor = Actor::customer($command->customer);
        $reservation = $incident->getReservation();
        $reason = sprintf('Incident #%d: the locker does not open.', (int) $incident->getId());

        if ($command->action === ApplyIncidentFallbackCommand::REASSIGN) {
            $this->reassigner->reassign($reservation, null, $actor, $reason, $now);
            $resolution = IncidentResolution::REASSIGNED;
        } else {
            $this->canceller->cancel($reservation, CancellationRefund::full(), $actor, $reason, $now);
            if ($reservation->getRefundStatus() === RefundStatus::FAILED) {
                // Cancelled but not refunded: the support takes over (the
                // cancellation email tells the customer).
                return $incident;
            }
            $resolution = IncidentResolution::REFUNDED;
        }

        $incident->resolve($resolution, null, null, $now);
        $this->incidents->save($incident);
        $this->auditTrail->add($actor->entry($reservation, ReservationAuditAction::INCIDENT_RESOLVED, null, [
            'incidentId' => $incident->getId(),
            'resolution' => $resolution->value,
        ], $now));

        return $incident;
    }
}
