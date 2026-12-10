<?php

namespace App\Payment\Application\HandleDisputeEvent;

/**
 * A dispute event reported by the provider, already authenticated.
 */
final readonly class HandleDisputeEventCommand
{
    public function __construct(
        public string $eventType,
        // The disputed payment.
        public string $paymentId,
        // Dispute status, as sent by the provider.
        public ?string $disputeStatus,
        public ?string $disputeId = null,
        // Disputed amount in cents; null when unknown.
        public ?int $amountCents = null,
    ) {
    }
}
