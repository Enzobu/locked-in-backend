<?php

namespace App\Booking\Application;

use App\Booking\Domain\Entity\Reservation;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PaymentGatewayInterface;
use Psr\Log\LoggerInterface;

/**
 * Cancels the payment of a PENDING reservation at the provider before the
 * reservation is cancelled or expired (#74, #76), so the customer can no
 * longer pay for a slot that is released.
 */
final class PendingPaymentCanceller
{
    public function __construct(
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return PaymentStatus|null the provider status of a payment that could not be
     *                            cancelled (SUCCEEDED, PROCESSING…), UNKNOWN when the
     *                            provider is unreachable; null when the payment is cancelled
     *                            or there is none
     */
    public function cancel(Reservation $reservation): ?PaymentStatus
    {
        $paymentId = $reservation->getPaymentIntentId();
        if ($paymentId === null || $paymentId === '') {
            return null;
        }

        try {
            $this->paymentGateway->cancelPayment($paymentId);

            return null;
        } catch (PaymentGatewayFailure $e) {
            $this->logger->warning('Payment {payment} of reservation {id} could not be cancelled: {error}', [
                'payment' => $paymentId,
                'id' => $reservation->getId(),
                'error' => $e->getMessage(),
            ]);
        }

        // Already succeeded, being processed, or already cancelled: read its status.
        try {
            $intent = $this->paymentGateway->retrievePayment($paymentId);
        } catch (PaymentGatewayFailure) {
            return PaymentStatus::UNKNOWN;
        }

        if ($intent->status === PaymentStatus::CANCELED) {
            return null;
        }

        if ($intent->status === PaymentStatus::SUCCEEDED) {
            $reservation->recordPaymentMethod($intent->paymentMethodId);
        }

        return $intent->status;
    }
}
