<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Device\Application\OpenLocker\OpenLocker;
use App\Device\Application\OpenLocker\OpenLockerCommand;
use App\Device\Application\RevokeDeviceCredentials\RevokeDeviceCredentials;
use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Entity\LockerEvent;
use App\Device\Domain\Enum\LockerActionStatus;
use App\Device\Domain\Enum\LockerCommandOutcome;
use App\Device\Infrastructure\Doctrine\Repository\LockerActionRepository;
use App\Device\Infrastructure\Doctrine\Repository\LockerDeviceRepository;
use App\Device\Infrastructure\WebSocket\PendingCommandRegistry;
use App\Device\Infrastructure\WebSocket\WebSocketLockerGateway;
use Redis;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Process\Process;

/**
 * End to end, with real processes: the WebSocket server (app:locker:ws-server)
 * and a fake locker board (tests/Double/Device/fake-locker-device.php) talk
 * over a real socket; the API side goes through OpenLocker and the real
 * WebSocketLockerGateway, and Redis carries the command and the answer.
 *
 * Needs the redis service of compose.yml (LOCKER_WS_REDIS_DSN, database 1 in
 * the test env); skipped when Redis cannot be reached.
 */
final class LockerWebSocketServerTest extends AbstractApiTestCase
{
    private const START_TIMEOUT_SECONDS = 15;

    private Redis $redis;
    private int $port;
    private ?Process $server = null;
    private ?Process $device = null;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            $redis = RedisAdapter::createConnection((string) ($_SERVER['LOCKER_WS_REDIS_DSN'] ?? $_ENV['LOCKER_WS_REDIS_DSN'] ?? ''));
            \assert($redis instanceof Redis);
            $redis->ping();
        } catch (\Throwable $e) {
            self::markTestSkipped('Redis is not reachable (start the redis service of compose.yml): '.$e->getMessage());
        }

        $this->redis = $redis;
        $this->redis->del(PendingCommandRegistry::OUTBOX_KEY);
        $this->port = $this->freePort();
        $this->server = $this->startServer();
    }

    protected function tearDown(): void
    {
        $this->device?->stop(1);
        $this->server?->stop(3);
        parent::tearDown();
    }

    public function testTheCommandReachesTheDeviceAndItsAnswerComesBack(): void
    {
        $locker = $this->lockerOn('it-board-1');
        $this->device = $this->startDevice('it-board-1', 'opened');

        $result = $this->openLocker()(new OpenLockerCommand($locker));

        self::assertSame(LockerCommandOutcome::OPENED, $result->outcome, (string) $result->error);
        self::assertSame('it-board-1', $result->deviceId);

        // What the board received: the welcome, then the command.
        $received = $this->deviceMessages();
        self::assertSame(['type', 'deviceId', 'protocol', 'serverTime'], array_keys($received[0]));
        self::assertSame(['welcome', 'it-board-1', 1], [$received[0]['type'], $received[0]['deviceId'], $received[0]['protocol']]);
        self::assertEqualsWithDelta(time(), $received[0]['serverTime'], 5);
        self::assertSame('command', $received[1]['type']);
        self::assertSame('open', $received[1]['action']);
        self::assertSame(1, $received[1]['channel']);
        self::assertArrayNotHasKey('locker', $received[1], 'the database id never reaches the device');
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $received[1]['correlationId']);
        // Signed and expiring (#71): the fake board checked both before opening.
        self::assertEqualsWithDelta(time() + 5, $received[1]['expiresAt'], 2);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $received[1]['signature']);
        self::assertArrayNotHasKey('deviceId', $received[1], 'routing data must not reach the device');
        self::assertArrayNotHasKey('lockerId', $received[1], 'routing data must not reach the device');

        $this->em->clear();
        $action = $this->em->getRepository(LockerAction::class)->findOneBy([]);
        self::assertSame(LockerActionStatus::SUCCESS, $action?->getStatus());

        // The server records the command's journey, and the board's presence
        // on the lockers it drives (at identify time).
        // (The door event that follows may or may not be recorded yet.)
        $events = array_values(array_filter($this->eventTypes($locker), static fn (string $type): bool => str_starts_with($type, 'command_')));
        self::assertSame(['command_sent', 'command_result'], $events);
        self::assertNotNull($this->em->find(Locker::class, $locker->getId())?->getLastSeenAt());
    }

    public function testTheDeviceAnswerIsTranslatedIntoAnOutcome(): void
    {
        $locker = $this->lockerOn('it-board-2');
        $this->device = $this->startDevice('it-board-2', 'already_open');

        $result = $this->openLocker()(new OpenLockerCommand($locker));

        self::assertSame(LockerCommandOutcome::ALREADY_OPEN, $result->outcome);
    }

    public function testACommandForADisconnectedDeviceFailsWithoutWaiting(): void
    {
        $locker = $this->lockerOn('it-board-absent');

        $startedAt = microtime(true);
        $result = $this->openLocker()(new OpenLockerCommand($locker));

        // Unreachable: reported like a timeout (504), but at once.
        self::assertSame(LockerCommandOutcome::TIMEOUT, $result->outcome);
        self::assertSame('device_offline', $result->error);
        self::assertLessThan(2.0, microtime(true) - $startedAt, 'the API must not wait for the timeout');
        self::assertSame(['command_undeliverable'], $this->eventTypes($locker));
    }

    public function testAnExpiredCommandIsNeverDelivered(): void
    {
        $locker = $this->lockerOn('it-board-3');
        $this->device = $this->startDevice('it-board-3', 'opened');

        // As if the server had been down while the API was waiting.
        $this->server?->stop(3);
        $result = (new PendingCommandRegistry($this->redis, new NativeClock()))
            ->dispatchAndWait('it-board-3', ['type' => 'command', 'action' => 'open', 'channel' => 1], 300, $locker->getId());
        self::assertNull($result);

        $this->server = $this->startServer();
        $this->device = $this->startDevice('it-board-3', 'opened');
        $this->waitFor(fn (): bool => $this->eventTypes($locker) !== [], 'the expired command to be dropped');

        self::assertSame(['command_expired'], $this->eventTypes($locker));
        self::assertSame(['welcome'], array_column($this->deviceMessages(), 'type'));
    }

    public function testABoardWithoutTheRightSecretIsRejected(): void
    {
        $locker = $this->lockerOn('it-board-4');
        $this->device = $this->startDevice('it-board-4', 'opened', 'not-the-right-secret', waitForIdentify: false);

        $this->waitFor(fn (): bool => !$this->device->isRunning(), 'the board to be rejected');
        self::assertSame(
            [['received' => ['type' => 'error', 'error' => 'identify_rejected']], ['closed' => 1008, 'reason' => 'identify rejected']],
            $this->deviceLines(),
        );

        $result = $this->openLocker()(new OpenLockerCommand($locker));
        self::assertSame('device_offline', $result->error);
    }

    public function testRevokingTheSecretDisconnectsTheBoard(): void
    {
        $locker = $this->lockerOn('it-board-5');
        $this->device = $this->startDevice('it-board-5', 'opened');

        $revoke = new RevokeDeviceCredentials(
            new LockerDeviceRepository($this->em),
            new WebSocketLockerGateway(new PendingCommandRegistry($this->redis, new NativeClock())),
            new NativeClock(),
        );
        $revoke($locker->getDevice());

        $this->waitFor(fn (): bool => !$this->device->isRunning(), 'the board to be disconnected');
        self::assertSame(['closed' => 4001, 'reason' => 'credentials_revoked'], array_slice($this->deviceLines(), -1)[0]);

        $result = $this->openLocker()(new OpenLockerCommand($locker));
        self::assertSame(LockerCommandOutcome::FAILED, $result->outcome);
        self::assertSame('device_without_credentials', $result->error);
    }

    public function testTheBoardRefusesACommandThatIsNotSigned(): void
    {
        $locker = $this->lockerOn('it-board-6');
        $this->device = $this->startDevice('it-board-6', 'opened');

        // As an attacker with access to Redis, but not to the device secret, would do.
        $answer = (new PendingCommandRegistry($this->redis, new NativeClock()))
            ->dispatchAndWait('it-board-6', static fn (string $correlationId, int $expiresAt): array => [
                'type' => 'command', 'correlationId' => $correlationId, 'action' => 'open', 'channel' => 1, 'expiresAt' => $expiresAt, 'signature' => str_repeat('0', 64),
            ], 3000, $locker->getId());

        self::assertSame('invalid_signature', $answer['error'] ?? null);
        self::assertSame(LockerCommandOutcome::FAILED, WebSocketLockerGateway::translate('it-board-6', $answer)->outcome);
    }

    public function testDoorEventsAreRecordedAndAReturningBoardBringsItsLockersBack(): void
    {
        $locker = $this->lockerOn('it-board-7');
        // As DetectOfflineDevices left it while the board was away (#72).
        $locker->setStatus(LockerStatus::OFFLINE);
        $this->em->flush();

        $this->device = $this->startDevice('it-board-7', 'opened');
        $this->waitFor(fn (): bool => \in_array('device_online', $this->eventTypes($locker), true), 'the locker to come back online');
        $locker = $this->em->find(Locker::class, $locker->getId());
        self::assertSame(LockerStatus::AVAILABLE, $locker?->getStatus());

        $result = $this->openLocker()(new OpenLockerCommand($locker));
        self::assertSame(LockerCommandOutcome::OPENED, $result->outcome, (string) $result->error);

        $this->waitFor(fn (): bool => \in_array('door_opened', $this->eventTypes($locker), true), 'the door event to be recorded');
        $this->em->clear();
        $door = $this->em->getRepository(LockerEvent::class)->findOneBy(['locker' => $locker->getId(), 'type' => 'door_opened']);
        self::assertSame(['source' => 'event', 'commanded' => true, 'deviceId' => 'it-board-7', 'channel' => 1], $door?->getPayload());
        self::assertNotContains('alert_door_forced', $this->eventTypes($locker));
    }

    private function openLocker(): OpenLocker
    {
        $gateway = new WebSocketLockerGateway(new PendingCommandRegistry($this->redis, new NativeClock()));

        return new OpenLocker($gateway, new LockerActionRepository($this->em));
    }

    private function lockerOn(string $deviceId): Locker
    {
        $locker = $this->createLocker();
        $this->wireLocker($locker, $deviceId);

        return $locker;
    }

    private function startServer(): Process
    {
        $server = new Process(
            ['php', 'bin/console', 'app:locker:ws-server', '--env=test', '-vv', '--listen=127.0.0.1:'.$this->port],
            \dirname(__DIR__, 2),
        );
        $server->start();
        $this->waitFor(fn (): bool => $this->health($server) !== null, 'the WebSocket server to listen');

        return $server;
    }

    private function startDevice(string $deviceId, string $status, ?string $secret = null, bool $waitForIdentify = true): Process
    {
        $device = new Process(
            ['php', 'tests/Double/Device/fake-locker-device.php', 'ws://127.0.0.1:'.$this->port.'/', $deviceId, $status, $secret ?? $deviceId.'-fixture-secret'],
            \dirname(__DIR__, 2),
        );
        $device->start();
        if ($waitForIdentify) {
            $this->waitFor(fn (): bool => ($this->health()['devices'] ?? 0) > 0, 'the fake device to identify');
        }

        return $device;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function health(?Process $server = null): ?array
    {
        $server ??= $this->server;
        if ($server !== null && !$server->isRunning()) {
            self::fail("The WebSocket server stopped:\n".$server->getOutput().$server->getErrorOutput());
        }

        $body = @file_get_contents('http://127.0.0.1:'.$this->port.'/health');

        return \is_string($body) ? json_decode($body, true) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function deviceMessages(): array
    {
        return array_values(array_filter(array_map(
            static fn (array $line): mixed => $line['received'] ?? null,
            $this->deviceLines(),
        )));
    }

    /**
     * Everything the fake device printed: received frames, close, errors.
     *
     * @return list<array<string, mixed>>
     */
    private function deviceLines(): array
    {
        $lines = array_filter(explode("\n", (string) $this->device?->getOutput()));

        return array_values(array_map(static fn (string $line): array => (array) json_decode($line, true), $lines));
    }

    /**
     * @return list<string>
     */
    private function eventTypes(Locker $locker): array
    {
        $this->em->clear();
        $events = $this->em->getRepository(LockerEvent::class)->findBy(['locker' => $locker->getId()], ['id' => 'ASC']);

        return array_map(static fn (LockerEvent $event): string => (string) $event->getType()?->value, $events);
    }

    private function waitFor(callable $condition, string $what): void
    {
        $deadline = microtime(true) + self::START_TIMEOUT_SECONDS;
        while (microtime(true) < $deadline) {
            if ($condition()) {
                return;
            }
            usleep(50_000);
        }

        self::fail(\sprintf("Timed out waiting for %s.\nServer output:\n%s%s", $what, $this->server?->getOutput(), $this->server?->getErrorOutput()));
    }

    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        \assert($socket !== false);
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, strrpos($name, ':') + 1);
    }
}
