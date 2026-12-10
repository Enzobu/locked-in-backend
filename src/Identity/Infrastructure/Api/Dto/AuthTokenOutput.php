<?php

namespace App\Identity\Infrastructure\Api\Dto;

/**
 * A JWT to use right away: after the email verification (the customer is
 * logged in) and after a password change (the previous tokens are revoked).
 */
final class AuthTokenOutput
{
    public function __construct(
        public readonly string $token,
    ) {
    }
}
