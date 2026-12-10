<?php

namespace App\Booking\Application\SettleOvertime;

use App\Payment\Domain\Enum\PaymentFlow;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Exception\NoOutstandingOvertime;
use App\Booking\Domain\Exception\OvertimePaymentUnavailable;
use App\Booking\Domain\Exception\ReservationNotFound;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Payment\Application\PaymentCustomerResolver;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PaymentGatewayInterface;
use App\Payment\Domain\Port\PaymentRequest;

/**
 * The customer pays an unpaid overtime from the app (#75): declined off-session
 * charge, or one that needs an authentication (3-D Secure).
 *
 * Returns the client secret of a payment the customer confirms in the payment
 * sheet. A payment still waiting for the customer is reused; otherwise a new
 * one is created. The webhook marks the overtime paid.
 */
final class SettleOvertime
{
    private const AWAITING_CUSTOMER = [
        PaymentStatus::REQUIRES_ACTION,
        PaymentStatus::REQUIRES_PAYMENT_METHOD,
        PaymentStatus::REQUIRES_CONFIRMATION,
    ];

    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly PaymentCustomerResolver $paymentCustomers,
    ) {
    }

    /**
     * @throws ReservationNotFound        unknown reservation, or one of another customer
     * @throws NoOutstandingOvertime      nothing to pay
     * @throws OvertimePaymentUnavailable the provider could not create the payment
     */
    public function __invoke(SettleOvertimeCommand $command): SettleOvertimeResult
    {
        $reservation = $this->reservations->findById($command->reservationId);
        if ($reservation === null || !$reservation->isOwnedBy($command->customer)) {
            throw new ReservationNotFound($command->reservationId);
        }

        if (!$reservation->hasOutstandingOvertime()) {
            throw new NoOutstandingOvertime();
        }

        $clientSecret = $this->pendingPaymentSecret($reservation)
            ?? $this->createPayment($reservation, $command);

        $this->reservations->save($reservation);

        return new SettleOvertimeResult($reservation, $clientSecret);
    }

    /**
     * The client secret of the current overtime payment when it is waiting for the customer.
     */
    private function pendingPaymentSecret(Reservation $reservation): ?string
    {
        $paymentId = $reservation->getOvertimePaymentIntentId();
        if ($paymentId === null || !in_array($reservation->getOvertimePaymentStatus(), self::AWAITING_CUSTOMER, true)) {
            return null;
        }

        try {
            $intent = $this->paymentGateway->retrievePayment($paymentId);
        } catch (PaymentGatewayFailure) {
            return null;
        }

        $reservation->updateOvertimePaymentStatus($intent->status);

        return in_array($intent->status, self::AWAITING_CUSTOMER, true) ? $intent->clientSecret : null;
    }

    private function createPayment(Reservation $reservation, SettleOvertimeCommand $command): ?string
    {
        $idempotencyKey = $reservation->startOvertimeChargeAttempt(new \DateTimeImmutable());

        try {
            $intent = $this->paymentGateway->createPayment(new PaymentRequest(
                amountCents: $reservation->getOvertimeAmountCents(),
                currency: $reservation->getCurrency(),
                customerId: $this->paymentCustomers->resolve($command->customer),
                metadata: [
                    'reservation_id' => (string) $reservation->getId(),
                    'flow' => PaymentFlow::OVERTIME->value,
                    'customer_id' => (string) $command->customer->getId(),
                ],
                idempotencyKey: $idempotencyKey,
            ));
        } catch (PaymentGatewayFailure $e) {
            // The attempt counter moved: the next request uses a new key.
            $this->reservations->save($reservation);

            throw new OvertimePaymentUnavailable($e);
        }

        $reservation->recordOvertimePayment($intent->id, $intent->status);

        return $intent->clientSecret;
    }
}
