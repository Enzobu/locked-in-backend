<?php

namespace App\Identity\Infrastructure\Api\Dto;

/**
 * Password rules shared by registration, reset and change. Strength rules
 * beyond the length are tracked by #84.
 */
final class PasswordRules
{
    public const MIN_LENGTH = 8;
    // Bounds the cost of hashing an attacker-supplied value.
    public const MAX_LENGTH = 4096;
}
