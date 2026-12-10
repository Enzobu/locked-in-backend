<?php

namespace App\Payment\Infrastructure\Api\Dto\Admin;

/**
 * Link to the Stripe onboarding of a company (#98): single use, short-lived.
 */
final readonly class OnboardingLinkOutput
{
    public function __construct(
        public string $url,
        public \DateTimeImmutable $expiresAt,
    ) {
    }
}
