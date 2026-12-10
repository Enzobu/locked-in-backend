<?php

namespace App\Payment\Application\HandleRefundEvent;

use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Payment\Domain\Enum\RefundStatus;

/**
 * Records on the reservation the refund status reported by the provider
 * (#76): a refund requested at cancellation that completes or fails later, or
 * a refund made from the provider's dashboard.
 *
 * Only refunds of the initial payment are recorded. Idempotent.
 */
final class HandleRefundEvent
{
    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
    ) {
    }

    /**
     * @return bool false when no reservation was paid by this payment
     */
    public function __invoke(HandleRefundEventCommand $command): bool
    {
        $reservation = $this->reservations->findOneByPaymentId($command->paymentId);
        if ($reservation === null || $reservation->getPaymentIntentId() !== $command->paymentId) {
            return false;
        }

        $reservation->updateRefund(RefundStatus::fromProvider($command->refundStatus), $command->refundId, $command->amountCents);
        $this->reservations->save($reservation);

        return true;
    }
}
