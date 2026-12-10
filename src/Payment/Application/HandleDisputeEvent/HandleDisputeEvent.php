<?php

namespace App\Payment\Application\HandleDisputeEvent;

use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Payment\Domain\Enum\DisputeStatus;
use Psr\Log\LoggerInterface;

/**
 * Records on the reservation a dispute (chargeback) opened by the customer's
 * bank on its initial or overtime payment (charge.dispute.*, #82), and logs
 * it as a warning: a dispute needs an answer from the Stripe dashboard
 * within the deadline set by the bank. Idempotent.
 */
final class HandleDisputeEvent
{
    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return bool false when no reservation was paid by this payment
     */
    public function __invoke(HandleDisputeEventCommand $command): bool
    {
        $reservation = $this->reservations->findOneByPaymentId($command->paymentId);
        if ($reservation === null) {
            return false;
        }

        $status = DisputeStatus::fromProvider($command->disputeStatus);
        $reservation->recordDispute($status, $command->disputeId);
        $this->reservations->save($reservation);

        $this->logger->warning('Dispute {dispute} on payment {payment} of reservation {id}: {event}, status {status}, {amount} cents', [
            'dispute' => $command->disputeId,
            'payment' => $command->paymentId,
            'id' => $reservation->getId(),
            'event' => $command->eventType,
            'status' => $status->value,
            'amount' => $command->amountCents,
        ]);

        return true;
    }
}
