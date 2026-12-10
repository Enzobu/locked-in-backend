<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

use Clue\React\Redis\Factory as RedisFactory;
use Monolog\Attribute\WithMonologChannel;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use React\EventLoop\LoopInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Assembles the locker WebSocket server on an event loop: the WebSocket
 * listener, the Redis outbox consumer, the response sink and the hub timer.
 */
#[WithMonologChannel('locker_ws')]
final class LockerWebSocketDaemon
{
    // Seconds between two hub housekeeping runs (pings, timeouts).
    private const TICK_INTERVAL = 1.0;

    public function __construct(
        private readonly DeviceAuthenticator $authenticator,
        private readonly DeviceActivityRecorder $activity,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(LOCKER_WS_REDIS_DSN)%')]
        private readonly string $redisDsn,
        #[Autowire('%env(bool:LOCKER_WS_REQUIRE_TLS)%')]
        private readonly bool $requireTls = false,
    ) {
    }

    /**
     * Starts listening; the caller runs the loop. Returns a callback that
     * closes every connection and stops the server.
     *
     * @return callable(): void
     */
    public function start(string $listenAddress, LoopInterface $loop): callable
    {
        $redisUri = self::toClueRedisUri($this->redisDsn);
        $redis = new RedisFactory($loop);
        // Two connections: the outbox one is held by a blocking pop.
        $outboxClient = $redis->createLazyClient($redisUri);
        $responseClient = $redis->createLazyClient($redisUri);

        $hub = new LockerHub(
            $this->authenticator,
            new RedisResponseSink($responseClient, $this->logger),
            $this->activity,
            $this->clock,
            $this->logger,
        );

        $socket = (new WebSocketServer($hub, $this->requireTls))->listen($listenAddress, $loop);
        $consumer = new RedisOutboxConsumer($outboxClient, $hub, $this->logger);
        $consumer->start($loop);
        $timer = $loop->addPeriodicTimer(self::TICK_INTERVAL, $hub->tick(...));

        $this->logger->info('Locker WebSocket server listening.', ['address' => $socket->getAddress()]);

        return function () use ($loop, $socket, $consumer, $timer, $responseClient, $hub): void {
            $this->logger->info('Locker WebSocket server stopping.');
            $loop->cancelTimer($timer);
            $socket->close();
            $consumer->stop();
            $hub->closeAll();
            // Let the close frames and the last answers go out.
            $loop->addTimer(0.2, function () use ($responseClient, $loop): void {
                $responseClient->end();
                $loop->stop();
            });
        };
    }

    /**
     * Symfony's Redis DSN accepts "redis://password@host" (a lone user is the
     * password); clue/redis-react reads the password after a colon only.
     */
    public static function toClueRedisUri(string $dsn): string
    {
        if ($dsn === '') {
            throw new \InvalidArgumentException('LOCKER_WS_REDIS_DSN is empty: the locker WebSocket server needs Redis.');
        }

        $parts = parse_url($dsn);
        if ($parts === false || !isset($parts['user']) || isset($parts['pass'])) {
            return $dsn;
        }

        return preg_replace('#^([a-z+]+://)([^:@/]*)@#i', '$1:$2@', $dsn) ?? $dsn;
    }
}
