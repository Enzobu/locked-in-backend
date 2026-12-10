<?php

declare(strict_types=1);

namespace App\Device\Domain\Service;

/**
 * Secret of a locker board (#71), shared by the board and the backend.
 *
 * - The secret is 32 random bytes, base64url without padding (43 characters).
 *   It is shown once, when issued, and flashed into the board.
 * - The backend stores its SHA-256 (hex), compared at "identify": a fast hash
 *   is enough for a 256-bit random secret, which cannot be brute-forced.
 * - Commands are signed with a key derived from the secret,
 *   HMAC-SHA256(key = secret, message = SIGNING_KEY_LABEL), stored in hex.
 *   The board derives the same key from its secret. Knowing the signing key
 *   does not give the secret, so it cannot be used to identify as the board.
 */
final class DeviceSecret
{
    public const SIGNING_KEY_LABEL = 'locked-in/command-signing/v1';
    // Accepted format of a secret sent by a board, before any comparison.
    public const PATTERN = '/^[A-Za-z0-9_-]{16,128}$/';

    public static function generate(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /**
     * Hex of the key the commands are signed with.
     */
    public static function signingKey(string $secret): string
    {
        return hash_hmac('sha256', self::SIGNING_KEY_LABEL, $secret);
    }

    public static function isWellFormed(mixed $secret): bool
    {
        return \is_string($secret) && preg_match(self::PATTERN, $secret) === 1;
    }
}
