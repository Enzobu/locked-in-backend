<?php

declare(strict_types=1);

namespace App\Audit\Domain\Service;

/**
 * Request body kept in the audit log (#89): secrets masked at any depth
 * (passwords, device secrets, tokens), and bounded in size.
 */
final class AuditPayload
{
    public const MASK = '***';
    public const MAX_BYTES = 8192;
    private const SECRET_KEY = '/password|secret|token/i';

    /**
     * @param array<mixed> $payload
     *
     * @return array<mixed>
     */
    public static function sanitize(array $payload): array
    {
        $clean = self::mask($payload);
        $json = json_encode($clean, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PARTIAL_OUTPUT_ON_ERROR);
        if ($json === false || \strlen($json) > self::MAX_BYTES) {
            return ['_truncated' => true, '_keys' => array_slice(array_map('strval', array_keys($clean)), 0, 50)];
        }

        return $clean;
    }

    /**
     * @param array<mixed> $payload
     *
     * @return array<mixed>
     */
    private static function mask(array $payload): array
    {
        foreach ($payload as $key => $value) {
            if (\is_string($key) && preg_match(self::SECRET_KEY, $key) === 1) {
                $payload[$key] = self::MASK;
            } elseif (\is_array($value)) {
                $payload[$key] = self::mask($value);
            }
        }

        return $payload;
    }
}
