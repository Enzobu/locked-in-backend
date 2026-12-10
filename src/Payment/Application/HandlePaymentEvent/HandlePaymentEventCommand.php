<?php

namespace App\Payment\Application\HandlePaymentEvent;

/**
 * A payment event reported by the provider, already authenticated.
 */
final readonly class HandlePaymentEventCommand
{
    public function __construct(
        public string $eventType,
        public string $paymentId,
        // Payment status reported with the event, as sent by the provider.
        public ?string $paymentStatus = null,
        // "initial" or "overtime", from the payment metadata; guessed when missing.
        public ?string $flow = null,
        public ?int $reservationId = null,
        // Payment method used by the payment, charged later for the overtime.
        public ?string $paymentMethodId = null,
        // Amount received (or requested) in cents and its currency, checked against the
        // reservation on success (#82); null when not sent.
        public ?int $amountCents = null,
        public ?string $currency = null,
    ) {
    }
}
