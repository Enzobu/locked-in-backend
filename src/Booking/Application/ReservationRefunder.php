<?php

namespace App\Booking\Application;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Exception\InvalidRefundAmount;
use App\Booking\Domain\Exception\NothingToRefund;
use App\Payment\Domain\Enum\RefundStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PaymentGatewayInterface;
use App\Payment\Domain\Port\Refund;
use Psr\Log\LoggerInterface;

/**
 * Refunds the initial payment of a reservation, in full or in part (#76,
 * #88, #99), through the payment port of the Payment module.
 *
 * - What can be refunded: the amount paid minus what was already refunded
 *   (Reservation::getRefundableAmountCents()). The overtime charge is not
 *   refunded here.
 * - Each refund carries its own idempotency key
 *   (Reservation::startRefundRequest()): a replayed request never refunds
 *   twice, a further partial refund is a new request.
 * - A refund the provider rejects or cannot take is recorded as FAILED and
 *   returned, never thrown: the caller decides (a cancellation goes on).
 *
 * Does not save the reservation: the caller does.
 */
final class ReservationRefunder
{
    public function __construct(
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param int|null $amountCents null refunds everything left
     *
     * @throws NothingToRefund     when nothing is left to refund
     * @throws InvalidRefundAmount when the amount is below 1 cent or above what is left
     */
    public function refund(Reservation $reservation, ?int $amountCents = null): RefundResult
    {
        $refundable = $reservation->getRefundableAmountCents();
        if ($refundable <= 0) {
            throw new NothingToRefund();
        }

        $amountCents ??= $refundable;
        if ($amountCents < 1 || $amountCents > $refundable) {
            throw new InvalidRefundAmount($refundable);
        }

        // Nothing refunded yet and everything asked: a plain full refund.
        $isFirstFullRefund = $amountCents === $reservation->getPlannedAmountCents() && $reservation->getRefundAmountCents() === 0;
        $idempotencyKey = $reservation->startRefundRequest();

        try {
            $refund = $this->paymentGateway->refund(
                (string) $reservation->getPaymentIntentId(),
                $idempotencyKey,
                $isFirstFullRefund ? null : $amountCents,
            );
        } catch (PaymentGatewayFailure $e) {
            $this->logger->error('Refund failed for reservation {id}: {error}', [
                'id' => $reservation->getId(),
                'error' => $e->getMessage(),
            ]);
            $reservation->recordAdditionalRefund(RefundStatus::FAILED, null, 0);

            return new RefundResult(RefundStatus::FAILED, $amountCents, null, $e->providerUnavailable);
        }

        $refunded = $refund->amountCents > 0 ? min($refund->amountCents, $amountCents) : $amountCents;
        $reservation->recordAdditionalRefund($refund->status, $refund->id, $refunded);

        return new RefundResult($refund->status, $refunded, $refund->id, false);
    }

    public static function isAccepted(Refund|RefundResult $refund): bool
    {
        return in_array($refund->status, [RefundStatus::PENDING, RefundStatus::REQUIRES_ACTION, RefundStatus::SUCCEEDED], true);
    }
}
