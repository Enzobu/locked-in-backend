<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket;

use Psr\Clock\ClockInterface;
use Redis;
use Symfony\Component\Uid\Uuid;

/**
 * API side of the Redis queue between Apache and the WebSocket server
 * (app:locker:ws-server):
 *
 * - commands are pushed to a single outbox list, consumed by the server;
 * - the server pushes the device answer to a list per command, which the
 *   API waits on with BLPOP (no busy loop holding an Apache worker).
 *
 * A command carries an expiry: the server drops it instead of delivering it
 * once the API has stopped waiting, so a locker never opens after the
 * customer was told it timed out.
 */
final class PendingCommandRegistry
{
    public const OUTBOX_KEY = 'locker_ws:outbox';
    public const RESPONSE_PREFIX = 'locker_ws:response:';
    // A late answer stays readable this long, then Redis drops it.
    public const RESPONSE_TTL_SECONDS = 15;

    public function __construct(
        private readonly Redis $redis,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Pushes the message for the device and waits for its answer.
     *
     * @param array<string, mixed> $message
     *
     * @return array<string, mixed>|null the device answer, null on timeout
     */
    public function dispatchAndWait(string $deviceId, array $message, int $timeoutMs = 5000, ?int $lockerId = null): ?array
    {
        $now = (float) $this->clock->now()->format('U.u');
        $envelope = new CommandEnvelope(
            Uuid::v7()->toRfc4122(),
            $deviceId,
            round($now + $timeoutMs / 1000, 3),
            $message,
            $lockerId,
        );

        $this->redis->rPush(self::OUTBOX_KEY, $envelope->toJson());

        return $this->waitForResponse($envelope->correlationId, $timeoutMs);
    }

    public static function responseKey(string $correlationId): string
    {
        return self::RESPONSE_PREFIX.$correlationId;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function waitForResponse(string $correlationId, int $timeoutMs): ?array
    {
        // Redis >= 6 accepts a decimal timeout; 0 would mean "wait forever".
        $timeout = max(0.01, $timeoutMs / 1000);
        $popped = $this->redis->blPop([self::responseKey($correlationId)], $timeout);

        if (!\is_array($popped) || !\is_string($popped[1] ?? null) || $popped[1] === '') {
            return null;
        }

        $decoded = json_decode($popped[1], true, 512, JSON_THROW_ON_ERROR);

        return \is_array($decoded) ? $decoded : [];
    }
}
