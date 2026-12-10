<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

use App\Device\Infrastructure\WebSocket\CommandEnvelope;
use App\Device\Infrastructure\WebSocket\PendingCommandRegistry;
use Clue\React\Redis\Client;
use Psr\Log\LoggerInterface;
use React\EventLoop\LoopInterface;

/**
 * Consumes the Redis outbox filled by PendingCommandRegistry with a blocking
 * pop on a dedicated connection, without blocking the event loop.
 */
final class RedisOutboxConsumer
{
    // Seconds a BLPOP waits before being issued again.
    private const POP_TIMEOUT = 5;
    // Seconds to wait before retrying after a Redis error.
    private const RETRY_DELAY = 1.0;

    private bool $running = false;

    public function __construct(
        private readonly Client $redis,
        private readonly LockerHub $hub,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function start(LoopInterface $loop): void
    {
        $this->running = true;
        $this->popNext($loop);
    }

    public function stop(): void
    {
        $this->running = false;
        $this->redis->close();
    }

    private function popNext(LoopInterface $loop): void
    {
        if (!$this->running) {
            return;
        }

        // Control requests first: a disconnect must not wait behind commands.
        // Redis commands are magic methods of the client (see RedisResponseSink).
        $this->redis->__call('blpop', [PendingCommandRegistry::CONTROL_KEY, PendingCommandRegistry::OUTBOX_KEY, (string) self::POP_TIMEOUT])->then(
            function (mixed $popped) use ($loop): void {
                if (\is_array($popped) && \is_string($popped[1] ?? null)) {
                    $popped[0] === PendingCommandRegistry::CONTROL_KEY ? $this->handleControl($popped[1]) : $this->handle($popped[1]);
                }
                $this->popNext($loop);
            },
            function (\Throwable $error) use ($loop): void {
                if (!$this->running) {
                    return;
                }
                $this->logger->error('Redis outbox unavailable, retrying.', ['error' => $error->getMessage()]);
                $loop->addTimer(self::RETRY_DELAY, fn () => $this->popNext($loop));
            },
        );
    }

    private function handle(string $raw): void
    {
        try {
            $envelope = CommandEnvelope::fromJson($raw);
        } catch (\InvalidArgumentException $e) {
            $this->logger->error('Dropped an invalid locker command from the outbox.', ['error' => $e->getMessage()]);

            return;
        }

        try {
            $this->hub->dispatch($envelope);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to dispatch a locker command.', [
                'correlationId' => $envelope->correlationId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function handleControl(string $raw): void
    {
        $request = json_decode($raw, true);
        if (!\is_array($request) || ($request['action'] ?? null) !== 'disconnect' || !\is_string($request['deviceId'] ?? null)) {
            $this->logger->error('Dropped an invalid control request.', ['request' => $raw]);

            return;
        }

        $this->hub->disconnect($request['deviceId'], \is_string($request['reason'] ?? null) ? $request['reason'] : 'disconnected');
    }
}
