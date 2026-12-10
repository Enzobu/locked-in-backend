<?php

namespace App\Payment\Domain\Port;

/**
 * A charge to request from the payment provider.
 */
final readonly class PaymentRequest
{
    /**
     * @param array<string, string> $metadata copied on the payment, read back by the webhook
     */
    public function __construct(
        public int $amountCents,
        public string $currency,
        public string $customerId,
        public array $metadata = [],
        public ?string $idempotencyKey = null,
        // Saved payment method to charge off session; the customer's default one when null.
        public ?string $paymentMethodId = null,
        // Saves the payment method for later off-session charges (the overtime). Only
        // with the customer's consent (#92).
        public bool $savePaymentMethod = false,
    ) {
    }
}
