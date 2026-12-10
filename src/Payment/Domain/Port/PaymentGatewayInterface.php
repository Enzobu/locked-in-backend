<?php

namespace App\Payment\Domain\Port;

use App\Payment\Domain\Exception\PaymentGatewayFailure;

/**
 * Port to the payment provider (Stripe). Implemented in Payment/Infrastructure.
 *
 * Every method throws PaymentGatewayFailure when the provider cannot be reached
 * or rejects the request.
 */
interface PaymentGatewayInterface
{
    /**
     * Creates a customer on the provider side and returns its id.
     *
     * @throws PaymentGatewayFailure
     */
    public function createCustomer(string $email, string $name): string;

    /**
     * Creates a payment the customer confirms from the app. The payment method
     * is saved so later charges can be made off session.
     *
     * @throws PaymentGatewayFailure
     */
    public function createPayment(PaymentRequest $request): PaymentIntent;

    /**
     * @throws PaymentGatewayFailure
     */
    public function retrievePayment(string $paymentId): PaymentIntent;

    /**
     * Charges the customer's saved payment method without the customer being present.
     *
     * @throws PaymentGatewayFailure
     */
    public function chargeOffSession(PaymentRequest $request): PaymentIntent;

    /**
     * Fully refunds a payment.
     *
     * @throws PaymentGatewayFailure
     */
    public function refund(string $paymentId): Refund;
}
