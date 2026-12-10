<?php

namespace App\Payment\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Payment\Infrastructure\Api\Dto\CreatePaymentIntentInput;
use App\Payment\Infrastructure\Api\Dto\PaymentIntentOutput;
use App\Payment\Infrastructure\Api\Processor\CreatePaymentIntentProcessor;

/**
 * Payment of a reservation. Only creation is exposed; the payment is then
 * confirmed in the app and reported by the Stripe webhook.
 */
#[ApiResource(
    shortName: 'PaymentIntent',
    operations: [
        new Post(
            uriTemplate: '/payments/intents',
            name: 'api_payments_create_intent',
            security: "is_granted('ROLE_CUSTOMER')",
            input: CreatePaymentIntentInput::class,
            output: PaymentIntentOutput::class,
            processor: CreatePaymentIntentProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Book a slot and create its payment',
                description: 'Holds the slot (PENDING reservation) and creates the Stripe payment the app confirms (card only). startsAt and endsAt are ISO 8601 dates and times with an offset (2026-12-24T10:00:00+01:00 or ...Z), 400 without one; every date is returned in UTC. offSessionConsent=true is required: the card is saved to charge a possible overtime (422 otherwise). 403 until the legal documents in force are accepted (GET /api/customers/me/legal-acceptances). Responds 200 with idempotentReuse=true when an identical PENDING reservation already exists. A booking priced under 0.50 EUR is charged 0.50 EUR. When Stripe fails the slot is released: 503 (retry later) when Stripe is unavailable, 502 when it rejected the payment.',
            ),
        ),
    ],
    // Plain JSON first, as with the former hand-written controller. JSON-LD stays available.
    outputFormats: ['json' => ['application/json'], 'jsonld' => ['application/ld+json']],
    // Keep explicit nulls (paymentIntentId, clientSecret), as the controller did.
    normalizationContext: ['skip_null_values' => false],
)]
final class PaymentIntentResource
{
}
