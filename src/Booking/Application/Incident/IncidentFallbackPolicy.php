<?php

namespace App\Booking\Application\Incident;

use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Enum\IncidentType;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\FallbackNotAvailable;
use App\Booking\Domain\Repository\LockerDiagnosticsInterface;
use App\Booking\Domain\Service\LockerAccessPolicy;

/**
 * When the customer may solve an incident alone (#99): the locker does not
 * open, the reservation is paid and was never opened (nothing of theirs is
 * inside), it is in its opening window, and the platform itself confirms
 * the failure (locker offline or out of order, or last opening attempt
 * failed, see LockerDiagnostics::failureConfirmed()). Otherwise the support
 * handles it.
 */
final class IncidentFallbackPolicy
{
    public function __construct(
        private readonly LockerDiagnosticsInterface $diagnostics,
    ) {
    }

    public function isAvailable(Incident $incident, \DateTimeImmutable $now): bool
    {
        try {
            $this->assertAvailable($incident, $now);

            return true;
        } catch (FallbackNotAvailable) {
            return false;
        }
    }

    /**
     * @throws FallbackNotAvailable
     */
    public function assertAvailable(Incident $incident, \DateTimeImmutable $now): void
    {
        $reservation = $incident->getReservation();
        $startsAt = $reservation->getStartsAt();
        $endsAt = $reservation->getEndsAt();

        if ($incident->isResolved()
            || $incident->getType() !== IncidentType::LOCKER_WONT_OPEN
            || $reservation->getStatus() !== ReservationStatus::CONFIRMED
            || !$reservation->isPaid()
            || $startsAt === null || $endsAt === null
            || $now < $startsAt->modify(sprintf('-%d minutes', LockerAccessPolicy::EARLY_ACCESS_MINUTES))
            || $now >= $endsAt) {
            throw FallbackNotAvailable::notApplicable();
        }

        if (!$this->diagnostics->diagnose($reservation, $now)->failureConfirmed()) {
            throw FallbackNotAvailable::failureNotConfirmed();
        }
    }
}
