<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket;

use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Enum\LockerCommandOutcome;
use App\Device\Domain\Port\LockerCommandResult;
use App\Device\Domain\Port\LockerGatewayInterface;

/**
 * Sends locker commands through the Redis outbox consumed by the WebSocket
 * server, and translates the device answer into a business outcome. The
 * protocol is described in docs/locker-websocket.md.
 */
final class WebSocketLockerGateway implements LockerGatewayInterface
{
    // Error codes produced on this side of the link.
    public const ERROR_NOT_WIRED = 'locker_not_wired';
    public const ERROR_NO_CREDENTIALS = 'device_without_credentials';
    public const ERROR_TIMEOUT = 'timeout';
    public const ERROR_DEVICE_OFFLINE = 'device_offline';
    public const ERROR_UNEXPECTED_ANSWER = 'unexpected_answer';

    private const OPEN_TIMEOUT_MS = 5_000;
    // Error codes are short identifiers; anything else from the device is cut.
    private const ERROR_CODE_PATTERN = '/^[a-z0-9_]{1,64}$/';

    public function __construct(
        private readonly PendingCommandRegistry $pendingCommandRegistry,
    ) {
    }

    public function open(Locker $locker): LockerCommandResult
    {
        $device = $locker->getDevice();
        $channel = $locker->getChannel();
        if ($device === null || $channel === null) {
            // No default device: a locker that is not wired cannot be opened (#70).
            return new LockerCommandResult(LockerCommandOutcome::FAILED, null, self::ERROR_NOT_WIRED);
        }

        $deviceId = $device->getIdentifier();
        $signingKey = $device->getSigningKey();
        if ($signingKey === null) {
            // Revoked or never issued: the board cannot connect, and nothing can be signed for it (#71).
            return new LockerCommandResult(LockerCommandOutcome::FAILED, $deviceId, self::ERROR_NO_CREDENTIALS);
        }

        $response = $this->pendingCommandRegistry->dispatchAndWait(
            $deviceId,
            static function (string $correlationId, int $expiresAt) use ($deviceId, $signingKey, $channel): array {
                $command = ['correlationId' => $correlationId, 'action' => 'open', 'channel' => $channel, 'expiresAt' => $expiresAt];

                return ['type' => 'command'] + $command + ['signature' => CommandSigner::sign($signingKey, $deviceId, $command)];
            },
            self::OPEN_TIMEOUT_MS,
            $locker->getId(),
        );

        return self::translate($deviceId, $response);
    }

    public function disconnect(string $deviceIdentifier, string $reason): void
    {
        $this->pendingCommandRegistry->requestDisconnect($deviceIdentifier, $reason);
    }

    /**
     * @param array<string, mixed>|null $response the device answer, null on timeout
     */
    public static function translate(string $deviceId, ?array $response): LockerCommandResult
    {
        if ($response === null) {
            return new LockerCommandResult(LockerCommandOutcome::TIMEOUT, $deviceId, self::ERROR_TIMEOUT);
        }

        $type = $response['type'] ?? null;
        $error = self::errorCode($response['error'] ?? null);

        if ($type === 'error') {
            // Refused by the device (invalid_channel, invalid_signature…), or
            // not delivered by the server (device_offline).
            $error ??= self::ERROR_UNEXPECTED_ANSWER;
            $outcome = $error === self::ERROR_DEVICE_OFFLINE ? LockerCommandOutcome::TIMEOUT : LockerCommandOutcome::FAILED;

            return new LockerCommandResult($outcome, $deviceId, $error);
        }

        if ($type !== 'command_result') {
            return new LockerCommandResult(LockerCommandOutcome::FAILED, $deviceId, self::ERROR_UNEXPECTED_ANSWER);
        }

        return match ($response['status'] ?? null) {
            'opened' => new LockerCommandResult(LockerCommandOutcome::OPENED, $deviceId),
            'already_open' => new LockerCommandResult(LockerCommandOutcome::ALREADY_OPEN, $deviceId),
            'failed' => new LockerCommandResult(LockerCommandOutcome::FAILED, $deviceId, $error ?? 'failed'),
            default => new LockerCommandResult(LockerCommandOutcome::FAILED, $deviceId, self::ERROR_UNEXPECTED_ANSWER),
        };
    }

    private static function errorCode(mixed $error): ?string
    {
        return \is_string($error) && preg_match(self::ERROR_CODE_PATTERN, $error) === 1 ? $error : null;
    }
}
