<?php

namespace App\Payment\Domain\Port;

use App\Payment\Domain\Enum\PaymentStatus;

/**
 * A payment as known by the provider.
 */
final readonly class PaymentIntent
{
    public function __construct(
        public ?string $id,
        public PaymentStatus $status,
        // Secret the mobile app uses to confirm the payment; null when unknown.
        public ?string $clientSecret = null,
        // Payment method used (or attached) by the payment; null when unknown.
        public ?string $paymentMethodId = null,
    ) {
    }
}
