<?php

namespace App\Tests\Unit\Device\Infrastructure\WebSocket;

use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Enum\LockerCommandOutcome;
use App\Device\Infrastructure\WebSocket\CommandEnvelope;
use App\Device\Infrastructure\WebSocket\PendingCommandRegistry;
use App\Device\Infrastructure\WebSocket\WebSocketLockerGateway;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Redis;
use Symfony\Component\Clock\MockClock;

final class WebSocketLockerGatewayTest extends TestCase
{
    public function testOpenReturnsTimeoutWhenDeviceDoesNotRespond(): void
    {
        $registry = $this->registry($this->redisReturningResponse(null));
        $locker = (new Locker())->setDeviceId('device-a');

        $result = (new WebSocketLockerGateway($registry, 'default-device'))->open($locker);

        self::assertSame(LockerCommandOutcome::TIMEOUT, $result->outcome);
        self::assertSame('timeout', $result->error);
        self::assertSame('device-a', $result->deviceId);
        self::assertFalse($result->isSuccessful());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, LockerCommandOutcome, ?string}>
     */
    public static function deviceResponses(): iterable
    {
        yield 'opened' => [['status' => 'opened'], LockerCommandOutcome::OPENED, null];
        yield 'already open' => [['status' => 'already_open'], LockerCommandOutcome::ALREADY_OPEN, null];
        yield 'failed with error' => [['status' => 'failed', 'error' => 'jammed'], LockerCommandOutcome::FAILED, 'jammed'];
        yield 'failed without reason' => [['status' => 'failed'], LockerCommandOutcome::FAILED, 'Device reported status "failed".'];
        yield 'unknown status' => [['status' => 'weird'], LockerCommandOutcome::FAILED, 'Device reported status "weird".'];
        // Firmware error frames carry no status field (#70).
        yield 'error without status' => [['type' => 'error', 'message' => 'bad channel'], LockerCommandOutcome::FAILED, 'bad channel'];
        // Answered by the WebSocket server when the device is not connected.
        yield 'device offline' => [['type' => 'error', 'error' => 'device_offline'], LockerCommandOutcome::FAILED, 'device_offline'];
        yield 'empty answer' => [[], LockerCommandOutcome::FAILED, 'Device answered without a status.'];
    }

    /**
     * @param array<string, mixed> $response
     */
    #[DataProvider('deviceResponses')]
    public function testOpenMapsDeviceResponseToBusinessOutcome(array $response, LockerCommandOutcome $expected, ?string $expectedError): void
    {
        $registry = $this->registry($this->redisReturningResponse($response));

        $result = (new WebSocketLockerGateway($registry, 'default-device'))->open(new Locker());

        self::assertSame($expected, $result->outcome);
        self::assertSame($expectedError, $result->error);
    }

    public function testOpenPushesAnExpiringCommandToTheOutboxAndWaitsOnItsResponseList(): void
    {
        $pushed = null;
        $redis = $this->createMock(Redis::class);
        $redis->expects(self::once())
            ->method('rPush')
            ->with(PendingCommandRegistry::OUTBOX_KEY, self::callback(static function (string $payload) use (&$pushed): bool {
                $pushed = CommandEnvelope::fromJson($payload);

                return true;
            }))
            ->willReturn(1);
        $redis->expects(self::once())
            ->method('blPop')
            ->with(self::callback(static function (array $keys) use (&$pushed): bool {
                return $keys === [PendingCommandRegistry::responseKey($pushed->correlationId)];
            }), 5.0)
            ->willReturn(['key', json_encode(['status' => 'opened'], JSON_THROW_ON_ERROR)]);

        $locker = (new Locker())->setDeviceId('device-a');
        $result = (new WebSocketLockerGateway($this->registry($redis), 'default-device'))->open($locker);

        self::assertSame(LockerCommandOutcome::OPENED, $result->outcome);
        self::assertInstanceOf(CommandEnvelope::class, $pushed);
        self::assertSame('device-a', $pushed->deviceId);
        self::assertSame(['type' => 'command', 'action' => 'open', 'locker' => null], $pushed->message);
        self::assertNull($pushed->lockerId);
        // Expires when the API stops waiting: 2026-12-10 10:00:00 UTC + 5 s.
        self::assertSame((float) (new \DateTimeImmutable('2026-12-10 10:00:05 UTC'))->getTimestamp(), $pushed->expiresAt);
    }

    public function testOpenFallsBackToTheDefaultDeviceWhenTheLockerHasNone(): void
    {
        $registry = $this->registry($this->redisReturningResponse(['status' => 'opened']));
        $gateway = new WebSocketLockerGateway($registry, 'default-device');

        self::assertSame('default-device', $gateway->open(new Locker())->deviceId);
        self::assertSame('default-device', $gateway->open((new Locker())->setDeviceId(''))->deviceId);
    }

    private function registry(Redis $redis): PendingCommandRegistry
    {
        return new PendingCommandRegistry($redis, new MockClock('2026-12-10 10:00:00', 'UTC'));
    }

    /**
     * @param array<string, mixed>|null $response
     */
    private function redisReturningResponse(?array $response): Redis
    {
        $redis = $this->createStub(Redis::class);
        $redis->method('rPush')->willReturn(1);
        $redis->method('blPop')->willReturn($response === null ? [] : ['key', json_encode($response, JSON_THROW_ON_ERROR)]);

        return $redis;
    }
}
