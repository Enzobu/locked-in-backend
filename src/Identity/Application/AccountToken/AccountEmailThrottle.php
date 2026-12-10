<?php

namespace App\Identity\Application\AccountToken;

use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Caps the emails sent to one address by the public endpoints (registration,
 * verification resend, forgotten password), so they cannot be used to flood
 * a mailbox. Over the limit, nothing is sent but the API answers as usual:
 * the response must not depend on the address (#62).
 *
 * The per-IP limits are applied before, on the HTTP requests.
 */
final class AccountEmailThrottle
{
    public function __construct(
        private readonly RateLimiterFactoryInterface $accountEmailAddressLimiter,
    ) {
    }

    public function allows(string $normalizedEmail): bool
    {
        return $this->accountEmailAddressLimiter->create('email-'.hash('sha256', $normalizedEmail))->consume()->isAccepted();
    }
}
