<?php

namespace App\Identity\Infrastructure\Api\Dto;

/**
 * 202 answer of the public account endpoints. Always the same, whether the
 * address has an account or not (#62): the outcome is only told by email.
 */
final class AcceptedRequestOutput
{
    public function __construct(
        public readonly string $message,
    ) {
    }
}
