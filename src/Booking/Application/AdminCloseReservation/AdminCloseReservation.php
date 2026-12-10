<?php

namespace App\Booking\Application\AdminCloseReservation;

use App\Booking\Application\Audit\Actor;
use App\Booking\Application\ReservationCloser;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationAuditAction;
use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Booking\Domain\Repository\ReservationAuditTrailInterface;

/**
 * Manual close by the back office (#88): a customer who left without
 * closing, or a reservation the support settles. Same rules as the
 * customer close (#75, server time, overtime charged off session), unless
 * the operator waives the overtime.
 */
final class AdminCloseReservation
{
    public function __construct(
        private readonly ReservationCloser $closer,
        private readonly ReservationAuditTrailInterface $auditTrail,
    ) {
    }

    /**
     * @throws InvalidReservationTransition when the reservation is not CONFIRMED or ACTIVE
     */
    public function __invoke(Reservation $reservation, AdminCloseReservationCommand $command): Reservation
    {
        $now = new \DateTimeImmutable();
        $this->closer->close($reservation, $now, $command->waiveOvertime);

        $this->auditTrail->add(Actor::backOffice($command->operator)->entry($reservation, ReservationAuditAction::CLOSED, $command->reason, [
            'waiveOvertime' => $command->waiveOvertime,
            'overtimeMinutes' => $reservation->getOvertimeMinutes(),
            'overtimeAmountCents' => $reservation->getOvertimeAmountCents(),
            'overtimePaymentStatus' => $reservation->getOvertimePaymentStatus()->value,
        ], $now));

        return $reservation;
    }
}
