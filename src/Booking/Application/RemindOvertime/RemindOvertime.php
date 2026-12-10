<?php

namespace App\Booking\Application\RemindOvertime;

use App\Booking\Application\Audit\Actor;
use App\Booking\Application\Notification\ReservationNotifier;
use App\Booking\Application\OvertimeCharger;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationAuditAction;
use App\Booking\Domain\Exception\NoOutstandingOvertime;
use App\Booking\Domain\Repository\ReservationAuditTrailInterface;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Payment\Domain\Enum\PaymentStatus;

/**
 * Follow-up of an unpaid overtime by the back office (#88):
 *
 * - when the customer consented to the off-session charge (#92) and the
 *   last charge was declined or cancelled, the charge is tried again now,
 *   whatever the number of automatic retries (#75);
 * - otherwise (no consent, or authentication required), the charge cannot
 *   be made without the customer: they are sent the overtime email again,
 *   which asks them to pay in the app.
 *
 * In both cases the customer receives the overtime email with the outcome.
 */
final class RemindOvertime
{
    private const RETRYABLE = [PaymentStatus::FAILED, PaymentStatus::CANCELED, PaymentStatus::REQUIRES_PAYMENT_METHOD];

    public function __construct(
        private readonly OvertimeCharger $charger,
        private readonly ReservationRepositoryInterface $reservations,
        private readonly ReservationNotifier $notifier,
        private readonly ReservationAuditTrailInterface $auditTrail,
    ) {
    }

    /**
     * @throws NoOutstandingOvertime
     */
    public function __invoke(Reservation $reservation, RemindOvertimeCommand $command): RemindOvertimeResult
    {
        if (!$reservation->hasOutstandingOvertime()) {
            throw new NoOutstandingOvertime();
        }

        $now = new \DateTimeImmutable();
        $retry = $reservation->hasOffSessionConsent() && in_array($reservation->getOvertimePaymentStatus(), self::RETRYABLE, true);
        if ($retry) {
            $this->charger->charge($reservation, $now);
            $this->reservations->save($reservation);
        }

        $this->auditTrail->add(Actor::backOffice($command->operator)->entry(
            $reservation,
            $retry ? ReservationAuditAction::OVERTIME_CHARGE_RETRIED : ReservationAuditAction::OVERTIME_REMINDER_SENT,
            $command->reason,
            ['overtimeAmountCents' => $reservation->getOvertimeAmountCents(), 'overtimePaymentStatus' => $reservation->getOvertimePaymentStatus()->value],
            $now,
        ));
        $this->notifier->overtimeCharged($reservation);

        return new RemindOvertimeResult($reservation, $retry);
    }
}
