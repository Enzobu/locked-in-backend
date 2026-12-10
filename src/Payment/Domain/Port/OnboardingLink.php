<?php

namespace App\Payment\Domain\Port;

final readonly class OnboardingLink
{
    public function __construct(
        public string $url,
        public \DateTimeImmutable $expiresAt,
    ) {
    }
}
