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
    ) {
        parent::__construct($message);
    }
}
