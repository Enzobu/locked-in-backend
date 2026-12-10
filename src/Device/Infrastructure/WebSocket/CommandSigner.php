<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket;

/**
 * Signs the commands sent to a board (#71), with the key derived from its
 * secret (DeviceSecret::signingKey()). The board recomputes the signature and
 * refuses a command whose signature, expiry or correlation id (replay) is
 * wrong.
 *
 * Signed string, fields joined by "\n" (no JSON canonicalisation needed on
 * the board):
 *
 *   v1 \n <deviceId> \n <correlationId> \n <action> \n <channel> \n <expiresAt>
 *
 * signature = lowercase hex of HMAC-SHA256(key = raw bytes of the hex signing
 * key, message = signed string). See docs/locker-websocket.md for a test vector.
 */
final class CommandSigner
{
    public const VERSION = 'v1';

    /**
     * @param array{correlationId: string, action: string, channel: int, expiresAt: int} $command
     */
    public static function signedString(string $deviceId, array $command): string
    {
        return implode("\n", [
            self::VERSION,
            $deviceId,
            $command['correlationId'],
            $command['action'],
            (string) $command['channel'],
            (string) $command['expiresAt'],
        ]);
    }

    /**
     * @param string                                                                      $signingKey hex, from LockerDevice::getSigningKey()
     * @param array{correlationId: string, action: string, channel: int, expiresAt: int} $command
     */
    public static function sign(#[\SensitiveParameter] string $signingKey, string $deviceId, array $command): string
    {
        $key = hex2bin($signingKey);
        if ($key === false || $key === '') {
            throw new \InvalidArgumentException('The signing key must be a non-empty hex string.');
        }

        return hash_hmac('sha256', self::signedString($deviceId, $command), $key);
    }
}
