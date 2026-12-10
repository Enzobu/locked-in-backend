<?php

namespace App\Payment\Infrastructure\Api\Dto;

use App\Payment\Application\CreatePaymentIntent\CreatePaymentIntentResult;
use App\Payment\Domain\Enum\PaymentStatus;

/**
 * Response of POST /api/payments/intents.
 */
final class PaymentIntentOutput
{
    public function __construct(
        public readonly int $reservationId,
        public readonly int $amountCents,
        public readonly string $currency,
        public readonly ?string $paymentIntentId,
        // Secret the app passes to the Stripe payment sheet.
        public readonly ?string $clientSecret,
        public readonly PaymentStatus $status,
        // True when an identical PENDING reservation was reused (HTTP 200 instead of 201).
        public readonly bool $idempotentReuse,
    ) {
    }

    public static function fromResult(CreatePaymentIntentResult $result): self
    {
        $reservation = $result->reservation;

        return new self(
            reservationId: (int) $reservation->getId(),
            amountCents: $reservation->getPlannedAmountCents(),
            currency: $reservation->getCurrency(),
            paymentIntentId: $reservation->getPaymentIntentId(),
            clientSecret: $result->clientSecret,
            status: $reservation->getPaymentStatus(),
            idempotentReuse: $result->reused,
        );
    }
}
