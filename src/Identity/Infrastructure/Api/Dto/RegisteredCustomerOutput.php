<?php

namespace App\Identity\Infrastructure\Api\Dto;

/**
 * Response of POST /api/register: the new account and a JWT to use right away.
 */
final class RegisteredCustomerOutput
{
    public function __construct(
        public readonly int $id,
        public readonly string $email,
        public readonly string $token,
    ) {
    }
}
