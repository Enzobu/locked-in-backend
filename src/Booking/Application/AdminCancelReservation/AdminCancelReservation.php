<?php

namespace App\Booking\Application\AdminCancelReservation;

use App\Booking\Application\Audit\Actor;
use App\Booking\Application\CancelReservation\ReservationCanceller;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Exception\InvalidRefundAmount;
use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Booking\Domain\Exception\NothingToRefund;

/**
 * Cancellation by the back office (#88): same effects as the customer
 * cancellation (#76), with the refund chosen by the operator (the
 * cancellation policy by default, full, none or a given amount) and the
 * reason recorded in the audit trail.
 */
final class AdminCancelReservation
{
    public function __construct(
        private readonly ReservationCanceller $canceller,
    ) {
    }

    /**
     * @throws InvalidReservationTransition when the reservation is not PENDING or CONFIRMED
     * @throws InvalidRefundAmount
     * @throws NothingToRefund
     */
    public function __invoke(Reservation $reservation, AdminCancelReservationCommand $command): Reservation
    {
        return $this->canceller->cancel(
            $reservation,
            $command->refund,
            Actor::backOffice($command->operator),
            $command->reason,
            new \DateTimeImmutable(),
        );
    }
}
