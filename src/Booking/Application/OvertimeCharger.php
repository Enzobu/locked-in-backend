<?php

namespace App\Booking\Application;

use App\Payment\Domain\Enum\PaymentFlow;
use App\Booking\Domain\Entity\Reservation;
use App\Payment\Application\PaymentCustomerResolver;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PaymentGatewayInterface;
use App\Payment\Domain\Port\PaymentRequest;
use Psr\Log\LoggerInterface;

/**
 * Charges the overtime of a completed reservation off session, on the payment
 * method of its initial payment (#75), only when the customer consented to it
 * when booking (#92); otherwise the overtime is left for the customer to pay
 * in the app. Every request carries its own
 * idempotency key (Reservation::startOvertimeChargeAttempt()): a replayed
 * request never charges twice, a retry after a decline is a new charge.
 *
 * Does not save the reservation: the caller does.
 */
final class OvertimeCharger
{
    public function __construct(
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly PaymentCustomerResolver $paymentCustomers,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return bool true when the charge went through or is being processed,
     *              false when the overtime is still unpaid (declined, authentication
     *              required, provider unavailable)
     */
    public function charge(Reservation $reservation, \DateTimeImmutable $now): bool
    {
        $customer = $reservation->getCustomer() ?? throw new \LogicException('A reservation always has a customer.');

        if (!$reservation->hasOffSessionConsent()) {
            // No consent to charge the saved card (#92): the customer pays it in the app.
            $reservation->recordOvertimePayment(null, PaymentStatus::REQUIRES_PAYMENT_METHOD);

            return false;
        }

        $idempotencyKey = $reservation->startOvertimeChargeAttempt($now);

        try {
            $intent = $this->paymentGateway->chargeOffSession(new PaymentRequest(
                amountCents: $reservation->getOvertimeAmountCents(),
                currency: $reservation->getCurrency(),
                customerId: $this->paymentCustomers->resolve($customer),
                metadata: [
                    'reservation_id' => (string) $reservation->getId(),
                    'flow' => PaymentFlow::OVERTIME->value,
                    'customer_id' => (string) $customer->getId(),
                ],
                idempotencyKey: $idempotencyKey,
                paymentMethodId: $this->paymentMethodOf($reservation),
            ));
            $reservation->recordOvertimePayment($intent->id, $intent->status);
        } catch (PaymentGatewayFailure $e) {
            $this->logger->error('Overtime charge failed for reservation {id}: {error}', [
                'id' => $reservation->getId(),
                'error' => $e->getMessage(),
            ]);
            $reservation->recordOvertimePayment(null, PaymentStatus::FAILED);
        }

        return !$reservation->hasOutstandingOvertime();
    }

    /**
     * The payment method of the initial payment, recorded by the webhook. For
     * a reservation paid before it was recorded, it is read from the provider.
     */
    private function paymentMethodOf(Reservation $reservation): ?string
    {
        if ($reservation->getPaymentMethodId() !== null) {
            return $reservation->getPaymentMethodId();
        }

        $paymentId = $reservation->getPaymentIntentId();
        if ($paymentId === null || $paymentId === '') {
            return null;
        }

        try {
            $reservation->recordPaymentMethod($this->paymentGateway->retrievePayment($paymentId)->paymentMethodId);
        } catch (PaymentGatewayFailure) {
            // The provider falls back on the customer's default payment method.
        }

        return $reservation->getPaymentMethodId();
    }
}
