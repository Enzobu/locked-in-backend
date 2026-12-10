<?php

namespace App\Identity\Infrastructure\Api\Dto;

/**
 * A new session: a short-lived JWT (15 minutes) and the refresh token that
 * obtains the next ones (POST /api/token/refresh, 30 days, single use).
 * Returned after the email verification, a password change and a refresh.
 */
final class AuthTokenOutput
{
    public function __construct(
        public readonly string $token,
        public readonly string $refreshToken,
    ) {
    }
}
