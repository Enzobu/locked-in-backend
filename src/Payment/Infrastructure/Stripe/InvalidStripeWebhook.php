<?php

namespace App\Payment\Infrastructure\Stripe;

/**
 * A webhook request that is not an authentic, recent Stripe event. The
 * message is logged, never returned to the caller.
 */
final class InvalidStripeWebhook extends \RuntimeException
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
