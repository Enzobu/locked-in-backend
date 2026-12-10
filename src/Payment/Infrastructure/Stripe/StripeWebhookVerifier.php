<?php

namespace App\Payment\Infrastructure\Stripe;

use Stripe\Exception\SignatureVerificationException;
use Stripe\WebhookSignature;

/**
 * Authenticates a Stripe webhook request with the SDK (#82):
 *
 * - HMAC-SHA256 of "{t}.{payload}" with the endpoint secret, compared in
 *   constant time against every "v1" signature of the header (Stripe signs
 *   with the old and the new secret while a secret is being rolled);
 * - the timestamp "t" must be within TOLERANCE_SECONDS of the server time,
 *   so a captured request cannot be replayed later.
 */
final class StripeWebhookVerifier
{
    public const TOLERANCE_SECONDS = 300;

    public function __construct(
        private readonly string $webhookSecret,
    ) {
    }

    /**
     * @return array<mixed> the decoded event
     *
     * @throws InvalidStripeWebhook
     */
    public function verify(string $payload, ?string $signatureHeader): array
    {
        if (trim($this->webhookSecret) === '') {
            throw new InvalidStripeWebhook('Stripe webhook secret is not configured.');
        }

        if ($signatureHeader === null || $signatureHeader === '') {
            throw new InvalidStripeWebhook('Missing Stripe-Signature header.');
        }

        try {
            WebhookSignature::verifyHeader($payload, $signatureHeader, $this->webhookSecret, self::TOLERANCE_SECONDS);
        } catch (SignatureVerificationException $e) {
            throw new InvalidStripeWebhook($e->getMessage(), $e);
        }

        $event = json_decode($payload, true);
        if (!is_array($event)) {
            throw new InvalidStripeWebhook('Invalid webhook JSON payload.');
        }

        return $event;
    }
}
