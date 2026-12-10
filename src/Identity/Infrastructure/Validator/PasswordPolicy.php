<?php

namespace App\Identity\Infrastructure\Validator;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

/**
 * Password policy (#84), shared by every new password: customer registration,
 * reset and change, back office users created or edited by the admin API,
 * customer password set by an admin.
 *
 * Length rather than composition rules (NIST SP 800-63B): at least 8
 * characters, and a password known from a data breach is refused (Have I Been
 * Pwned, k-anonymity: only the first 5 characters of the SHA-1 hash leave the
 * server). When that service cannot be reached the check is skipped rather
 * than blocking the request. Disabled in the test environment (validator.yaml).
 * Requiring the password is up to each input (NotBlank), since it is optional
 * in the update inputs.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class PasswordPolicy extends Compound
{
    public const MIN_LENGTH = 8;
    // Bounds the cost of hashing an attacker-supplied value.
    public const MAX_LENGTH = 4096;

    /**
     * @param array<string, mixed> $options
     *
     * @return list<\Symfony\Component\Validator\Constraint>
     */
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\Length(min: self::MIN_LENGTH, max: self::MAX_LENGTH),
            new Assert\NotCompromisedPassword(skipOnError: true),
        ];
    }
}
