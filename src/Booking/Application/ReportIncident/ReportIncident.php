<?php

namespace App\Booking\Application\ReportIncident;

use App\Booking\Application\Audit\Actor;
use App\Booking\Application\Notification\ReservationNotifier;
use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationAuditAction;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\IncidentNotReportable;
use App\Booking\Domain\Exception\ReservationNotFound;
use App\Booking\Domain\Repository\IncidentRepositoryInterface;
use App\Booking\Domain\Repository\LockerDiagnosticsInterface;
use App\Booking\Domain\Repository\ReservationAuditTrailInterface;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;

/**
 * The customer reports a problem on one of their reservations (#99): a
 * locker that does not open, a door that does not close, a damaged locker.
 *
 * - Allowed on a paid reservation in progress or upcoming (CONFIRMED,
 *   ACTIVE), or ended less than 24 hours ago (belongings left inside after
 *   the automatic close, #74).
 * - Idempotent: the same problem still unresolved is returned as is, so a
 *   customer tapping twice does not open two tickets.
 * - The incident keeps a snapshot of the locker diagnostics (board
 *   presence, opening attempts, door events), and the back office of the
 *   locker's company is alerted by email.
 */
final class ReportIncident
{
    public const REPORTABLE_AFTER_END_HOURS = 24;

    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly IncidentRepositoryInterface $incidents,
        private readonly LockerDiagnosticsInterface $diagnostics,
        private readonly ReservationAuditTrailInterface $auditTrail,
        private readonly ReservationNotifier $notifier,
    ) {
    }

    /**
     * @throws ReservationNotFound   when the reservation does not exist or belongs to another customer
     * @throws IncidentNotReportable
     */
    public function __invoke(ReportIncidentCommand $command): ReportIncidentResult
    {
        $reservation = $this->reservations->findById($command->reservationId);
        if ($reservation === null || !$reservation->isOwnedBy($command->customer)) {
            throw new ReservationNotFound($command->reservationId);
        }

        $now = new \DateTimeImmutable();
        if (!self::isReportable($reservation, $now)) {
            throw new IncidentNotReportable();
        }

        $existing = $this->incidents->findUnresolved($reservation, $command->type);
        if ($existing !== null) {
            return new ReportIncidentResult($existing, false);
        }

        $incident = new Incident(
            $reservation,
            $command->type,
            $command->description,
            $this->diagnostics->diagnose($reservation, $now)->toArray(),
            $now,
        );
        $this->incidents->save($incident);

        $this->auditTrail->add(Actor::customer($command->customer)->entry($reservation, ReservationAuditAction::INCIDENT_REPORTED, $incident->getDescription(), [
            'incidentId' => $incident->getId(),
            'type' => $incident->getType()->value,
        ], $now));
        $this->notifier->incidentReported($incident);

        return new ReportIncidentResult($incident, true);
    }

    public static function isReportable(Reservation $reservation, \DateTimeImmutable $now): bool
    {
        if (in_array($reservation->getStatus(), ReservationStatus::paidAndOpen(), true)) {
            return $reservation->isPaid();
        }

        $endedAt = $reservation->getActualEndsAt() ?? $reservation->getEndsAt();

        return $reservation->getStatus() === ReservationStatus::COMPLETED
            && $endedAt !== null
            && $endedAt > $now->modify(sprintf('-%d hours', self::REPORTABLE_AFTER_END_HOURS));
    }
}
