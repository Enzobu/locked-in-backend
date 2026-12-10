<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

use App\Device\Infrastructure\WebSocket\PendingCommandRegistry;
use Clue\React\Redis\Client;
use Psr\Log\LoggerInterface;

/**
 * Pushes the device answer to the list the API process waits on with BLPOP.
 * Uses its own Redis connection: the outbox one is busy with a blocking pop.
 */
final class RedisResponseSink implements ResponseSink
{
    public function __construct(
        private readonly Client $redis,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function publish(string $correlationId, array $response): void
    {
        $key = PendingCommandRegistry::responseKey($correlationId);

        // Redis commands are magic methods of the client: called through __call()
        // so that static analysis knows them.
        $this->redis->__call('rpush', [$key, json_encode($response, JSON_THROW_ON_ERROR)])
            ->then(fn () => $this->redis->__call('expire', [$key, (string) PendingCommandRegistry::RESPONSE_TTL_SECONDS]))
            ->then(null, function (\Throwable $error) use ($correlationId): void {
                $this->logger->error('Could not hand a device answer back to the API.', [
                    'correlationId' => $correlationId,
                    'error' => $error->getMessage(),
                ]);
            });
    }
}
