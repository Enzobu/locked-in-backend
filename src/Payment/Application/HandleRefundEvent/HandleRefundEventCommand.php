<?php

namespace App\Payment\Application\HandleRefundEvent;

/**
 * A refund event reported by the provider, already authenticated.
 */
final readonly class HandleRefundEventCommand
{
    public function __construct(
        // The refunded payment.
        public string $paymentId,
        // Refund status, as sent by the provider.
        public ?string $refundStatus,
        public ?string $refundId = null,
        // Refunded amount in cents; null when unknown.
        public ?int $amountCents = null,
    ) {
    }
}
