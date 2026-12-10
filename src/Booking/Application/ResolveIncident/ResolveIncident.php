<?php

namespace App\Booking\Application\ResolveIncident;

use App\Booking\Application\Audit\Actor;
use App\Booking\Application\CancelReservation\CancellationRefund;
use App\Booking\Application\CancelReservation\ReservationCanceller;
use App\Booking\Application\Incident\LockerReassigner;
use App\Booking\Application\Incident\ReservationExtender;
use App\Booking\Application\Notification\ReservationNotifier;
use App\Booking\Application\RefundReservation\RefundReservation;
use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\IncidentResolution;
use App\Booking\Domain\Enum\ReservationAuditAction;
use App\Booking\Domain\Exception\BookingConflict;
use App\Booking\Domain\Exception\IncidentAlreadyResolved;
use App\Booking\Domain\Exception\InvalidRefundAmount;
use App\Booking\Domain\Exception\RefundFailed;
use App\Booking\Domain\Repository\IncidentRepositoryInterface;
use App\Booking\Domain\Repository\ReservationAuditTrailInterface;
use App\Payment\Domain\Enum\RefundStatus;

/**
 * Resolution of an incident by the support (#99), with the remedy applied
 * in the same call:
 *
 * - REFUNDED: refund in full or in part; a reservation not started yet
 *   (PENDING, CONFIRMED) is cancelled at the same time, since the customer
 *   will not use the locker;
 * - REASSIGNED: the reservation moves to the chosen locker, or to a free
 *   one of the same bay and size;
 * - EXTENDED: free extra time;
 * - REMOTE_OPENED: the door was opened remotely (admin locker opening, #89),
 *   recorded only;
 * - NO_ACTION: nothing to do, with a note.
 *
 * The incident is resolved only when the remedy succeeded; the customer is
 * told (email and push).
 */
final class ResolveIncident
{
    public function __construct(
        private readonly IncidentRepositoryInterface $incidents,
        private readonly RefundReservation $refundReservation,
        private readonly ReservationCanceller $canceller,
        private readonly LockerReassigner $reassigner,
        private readonly ReservationExtender $extender,
        private readonly ReservationAuditTrailInterface $auditTrail,
        private readonly ReservationNotifier $notifier,
    ) {
    }

    /**
     * @throws IncidentAlreadyResolved
     * @throws BookingConflict         when the remedy is not possible (status, locker booked, nothing to refund…)
     * @throws InvalidRefundAmount
     * @throws RefundFailed
     */
    public function __invoke(Incident $incident, ResolveIncidentCommand $command): Incident
    {
        $incident->assertUnresolved();

        $now = new \DateTimeImmutable();
        $actor = Actor::backOffice($command->operator);
        $reservation = $incident->getReservation();
        $reason = sprintf('Incident #%d', (int) $incident->getId()).($command->note !== null && trim($command->note) !== '' ? ': '.trim($command->note) : '.');

        match ($command->resolution) {
            IncidentResolution::REFUNDED => $this->refund($reservation, $command, $actor, $reason, $now),
            IncidentResolution::REASSIGNED => $this->reassigner->reassign($reservation, $command->locker, $actor, $reason, $now),
            IncidentResolution::EXTENDED => $this->extender->extend($reservation, (int) $command->extensionMinutes, $actor, $reason, $now),
            IncidentResolution::REMOTE_OPENED, IncidentResolution::NO_ACTION => $reservation,
        };

        $incident->resolve($command->resolution, $command->note, $command->operator, $now);
        $this->incidents->save($incident);
        $this->auditTrail->add($actor->entry($reservation, ReservationAuditAction::INCIDENT_RESOLVED, $command->note, [
            'incidentId' => $incident->getId(),
            'resolution' => $command->resolution->value,
        ], $now));
        $this->notifier->incidentResolved($incident);

        return $incident;
    }

    private function refund(Reservation $reservation, ResolveIncidentCommand $command, Actor $actor, string $reason, \DateTimeImmutable $now): Reservation
    {
        if (in_array($reservation->getStatus(), Reservation::CANCELLABLE_STATUSES, true)) {
            $refund = $command->refundAmountCents !== null ? CancellationRefund::partial($command->refundAmountCents) : CancellationRefund::full();

            $this->canceller->cancel($reservation, $refund, $actor, $reason, $now);
            // Cancelled, but not refunded: the incident stays open, the
            // refund can be asked again (the reservation is now cancelled).
            if ($reservation->getRefundStatus() === RefundStatus::FAILED) {
                throw new RefundFailed(false);
            }

            return $reservation;
        }

        return $this->refundReservation->refund($reservation, $command->refundAmountCents, $actor, $reason);
    }
}
