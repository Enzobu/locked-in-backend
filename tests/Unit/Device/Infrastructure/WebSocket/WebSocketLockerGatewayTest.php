<?php

namespace App\Tests\Unit\Device\Infrastructure\WebSocket;

use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Enum\LockerCommandOutcome;
use App\Device\Infrastructure\WebSocket\PendingCommandRegistry;
use App\Device\Infrastructure\WebSocket\WebSocketLockerGateway;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Redis;

final class WebSocketLockerGatewayTest extends TestCase
{
    public function testOpenReturnsTimeoutWhenDeviceDoesNotRespond(): void
    {
        $registry = new PendingCommandRegistry($this->redisReturningResponse(null));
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
        yield 'empty answer' => [[], LockerCommandOutcome::FAILED, 'Device answered without a status.'];
    }

    /**
     * @param array<string, mixed> $response
     */
    #[DataProvider('deviceResponses')]
    public function testOpenMapsDeviceResponseToBusinessOutcome(array $response, LockerCommandOutcome $expected, ?string $expectedError): void
    {
        $registry = new PendingCommandRegistry($this->redisReturningResponse($response));

        $result = (new WebSocketLockerGateway($registry, 'default-device'))->open(new Locker());

        self::assertSame($expected, $result->outcome);
        self::assertSame($expectedError, $result->error);
    }

    public function testOpenSendsTheCommandToTheLockerDevice(): void
    {
        $redis = $this->createMock(Redis::class);
        $redis->method('expire')->willReturn(true);
        $redis->method('get')->willReturn(json_encode(['status' => 'opened'], JSON_THROW_ON_ERROR));
        $redis->method('del')->willReturn(1);
        $redis->expects(self::once())
            ->method('rPush')
            ->with('locker_ws:outbox:device-a', self::callback(static function (string $payload): bool {
                $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);

                return $decoded['type'] === 'command'
                    && $decoded['action'] === 'open'
                    && $decoded['deviceId'] === 'device-a'
                    && isset($decoded['correlationId']);
            }))
            ->willReturn(1);

        $result = (new WebSocketLockerGateway(new PendingCommandRegistry($redis), 'default-device'))
            ->open((new Locker())->setDeviceId('device-a'));

        self::assertSame('device-a', $result->deviceId);
    }

    public function testOpenFallsBackToTheDefaultDeviceWhenTheLockerHasNone(): void
    {
        $registry = new PendingCommandRegistry($this->redisReturningResponse(['status' => 'opened']));
        $gateway = new WebSocketLockerGateway($registry, 'default-device');

        self::assertSame('default-device', $gateway->open(new Locker())->deviceId);
        self::assertSame('default-device', $gateway->open((new Locker())->setDeviceId(''))->deviceId);
    }

    public function testRegistryStoresAndPopsCommands(): void
    {
        $redis = $this->createMock(Redis::class);
        $redis->expects(self::once())->method('setEx')->willReturn(true);
        $redis->expects(self::once())->method('lPop')->willReturn(json_encode(['type' => 'command'], JSON_THROW_ON_ERROR));

        $registry = new PendingCommandRegistry($redis);
        $registry->storeResponse('correlation-id', ['status' => 'opened']);

        self::assertSame(['type' => 'command'], $registry->popNextCommand('device-a'));
    }

    public function testPopNextCommandReturnsNullForEmptyQueue(): void
    {
        $redis = $this->createStub(Redis::class);
        $redis->method('lPop')->willReturn(false);

        self::assertNull((new PendingCommandRegistry($redis))->popNextCommand('device-a'));
    }

    /**
     * @param array<string, mixed>|null $response
     */
    private function redisReturningResponse(?array $response): Redis
    {
        $redis = $this->createStub(Redis::class);
        $redis->method('rPush')->willReturn(1);
        $redis->method('expire')->willReturn(true);
        $redis->method('get')->willReturn($response === null ? false : json_encode($response, JSON_THROW_ON_ERROR));
        $redis->method('del')->willReturn(1);

        return $redis;
    }
}
