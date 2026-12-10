<?php

namespace App\Booking\Application\RefundReservation;

use App\Booking\Application\Audit\Actor;
use App\Booking\Application\Notification\ReservationNotifier;
use App\Booking\Application\ReservationRefunder;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationAuditAction;
use App\Booking\Domain\Exception\InvalidRefundAmount;
use App\Booking\Domain\Exception\NothingToRefund;
use App\Booking\Domain\Exception\RefundFailed;
use App\Booking\Domain\Repository\ReservationAuditTrailInterface;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;

/**
 * Refund by the back office, in full or in part, whatever the status of the
 * reservation (#88): commercial gesture, incident, dispute avoided… The
 * reservation itself is not changed. Several partial refunds can follow
 * each other, up to the amount paid.
 *
 * The attempt is recorded in the audit trail even when the provider fails;
 * the customer is told by email when it is accepted.
 */
final class RefundReservation
{
    public function __construct(
        private readonly ReservationRefunder $refunder,
        private readonly ReservationRepositoryInterface $reservations,
        private readonly ReservationAuditTrailInterface $auditTrail,
        private readonly ReservationNotifier $notifier,
    ) {
    }

    /**
     * @throws NothingToRefund
     * @throws InvalidRefundAmount
     * @throws RefundFailed        when the provider did not accept it (recorded on the reservation)
     */
    public function __invoke(Reservation $reservation, RefundReservationCommand $command): Reservation
    {
        return $this->refund($reservation, $command->amountCents, Actor::backOffice($command->operator), $command->reason);
    }

    /**
     * Also used by the resolution of an incident (#99).
     *
     * @param int|null $amountCents null: everything left to refund
     *
     * @throws NothingToRefund
     * @throws InvalidRefundAmount
     * @throws RefundFailed        when the provider did not accept it (recorded on the reservation)
     */
    public function refund(Reservation $reservation, ?int $amountCents, Actor $actor, ?string $reason): Reservation
    {
        $now = new \DateTimeImmutable();
        $result = $this->refunder->refund($reservation, $amountCents);

        $this->reservations->save($reservation);
        $this->auditTrail->add($actor->entry($reservation, ReservationAuditAction::REFUNDED, $reason, $result->toAuditDetails(), $now));

        if (!$result->isAccepted()) {
            throw new RefundFailed($result->providerUnavailable);
        }

        $this->notifier->reservationRefunded($reservation, $result->amountCents);

        return $reservation;
    }
}
