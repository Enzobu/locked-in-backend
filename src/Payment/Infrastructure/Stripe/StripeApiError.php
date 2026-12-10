<?php

namespace App\Payment\Infrastructure\Stripe;

/**
 * Error response of the Stripe API (HTTP status >= 400).
 */
final class StripeApiError extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus,
        public readonly ?string $stripeCode = null,
        // The payment intent attached to a card error (declined or authentication required).
        public readonly ?array $paymentIntent = null,
    ) {
        parent::__construct($message);
    }
}
