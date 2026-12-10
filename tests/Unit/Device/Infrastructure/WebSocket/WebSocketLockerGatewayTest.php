<?php

namespace App\Tests\Unit\Device\Infrastructure\WebSocket;

use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Enum\LockerCommandOutcome;
use App\Device\Domain\Service\DeviceSecret;
use App\Device\Infrastructure\WebSocket\CommandEnvelope;
use App\Device\Infrastructure\WebSocket\CommandSigner;
use App\Device\Infrastructure\WebSocket\PendingCommandRegistry;
use App\Device\Infrastructure\WebSocket\WebSocketLockerGateway;
use App\Tests\Double\Device\WiredLockers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Redis;
use Symfony\Component\Clock\MockClock;

final class WebSocketLockerGatewayTest extends TestCase
{
    public function testOpenReturnsTimeoutWhenDeviceDoesNotRespond(): void
    {
        $registry = $this->registry($this->redisReturningResponse(null));

        $result = (new WebSocketLockerGateway($registry))->open(WiredLockers::on('device-a'));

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
        yield 'opened' => [['type' => 'command_result', 'status' => 'opened'], LockerCommandOutcome::OPENED, null];
        yield 'already open' => [['type' => 'command_result', 'status' => 'already_open'], LockerCommandOutcome::ALREADY_OPEN, null];
        yield 'failed with error code' => [['type' => 'command_result', 'status' => 'failed', 'error' => 'jammed'], LockerCommandOutcome::FAILED, 'jammed'];
        yield 'failed without error code' => [['type' => 'command_result', 'status' => 'failed'], LockerCommandOutcome::FAILED, 'failed'];
        yield 'unknown status' => [['type' => 'command_result', 'status' => 'weird'], LockerCommandOutcome::FAILED, 'unexpected_answer'];
        yield 'no status' => [['type' => 'command_result'], LockerCommandOutcome::FAILED, 'unexpected_answer'];
        // Refused by the firmware: no status field (#70).
        yield 'device error' => [['type' => 'error', 'error' => 'invalid_channel'], LockerCommandOutcome::FAILED, 'invalid_channel'];
        yield 'device error with free text' => [['type' => 'error', 'error' => 'Bad channel!'], LockerCommandOutcome::FAILED, 'unexpected_answer'];
        yield 'device error without code' => [['type' => 'error'], LockerCommandOutcome::FAILED, 'unexpected_answer'];
        // Answered by the WebSocket server when the device is not connected: unreachable, like a timeout.
        yield 'device offline' => [['type' => 'error', 'error' => 'device_offline'], LockerCommandOutcome::TIMEOUT, 'device_offline'];
        yield 'no type' => [['status' => 'opened'], LockerCommandOutcome::FAILED, 'unexpected_answer'];
        yield 'empty answer' => [[], LockerCommandOutcome::FAILED, 'unexpected_answer'];
    }

    /**
     * @param array<string, mixed> $response
     */
    #[DataProvider('deviceResponses')]
    public function testOpenMapsDeviceResponseToBusinessOutcome(array $response, LockerCommandOutcome $expected, ?string $expectedError): void
    {
        $registry = $this->registry($this->redisReturningResponse($response));

        $result = (new WebSocketLockerGateway($registry))->open(WiredLockers::on('device-a'));

        self::assertSame($expected, $result->outcome);
        self::assertSame($expectedError, $result->error);
        self::assertSame('device-a', $result->deviceId);
    }

    public function testOpenPushesAnExpiringCommandForTheDoorChannelAndWaitsOnItsResponseList(): void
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
            ->willReturn(['key', json_encode(['type' => 'command_result', 'status' => 'opened'], JSON_THROW_ON_ERROR)]);

        $result = (new WebSocketLockerGateway($this->registry($redis)))->open(WiredLockers::on('device-a', 2));

        self::assertSame(LockerCommandOutcome::OPENED, $result->outcome);
        self::assertInstanceOf(CommandEnvelope::class, $pushed);
        self::assertSame('device-a', $pushed->deviceId);
        // The door index on the board, never the database id of the locker (#70),
        // with the expiry and a signature the board checks (#71).
        $expiresAt = (new \DateTimeImmutable('2026-12-10 10:00:05 UTC'))->getTimestamp();
        $signed = ['correlationId' => $pushed->correlationId, 'action' => 'open', 'channel' => 2, 'expiresAt' => $expiresAt];
        self::assertSame(
            ['type' => 'command'] + $signed + ['signature' => CommandSigner::sign(DeviceSecret::signingKey(WiredLockers::secret('device-a')), 'device-a', $signed)],
            $pushed->message,
        );
        self::assertSame($pushed->message, $pushed->deviceMessage());
        self::assertNull($pushed->lockerId);
        // Expires when the API stops waiting: 2026-12-10 10:00:00 UTC + 5 s.
        self::assertSame((float) (new \DateTimeImmutable('2026-12-10 10:00:05 UTC'))->getTimestamp(), $pushed->expiresAt);
    }

    public function testALockerWithoutDoorIsNotOpenedAndNothingIsSent(): void
    {
        $redis = $this->createMock(Redis::class);
        $redis->expects(self::never())->method('rPush');
        $redis->expects(self::never())->method('blPop');

        $result = (new WebSocketLockerGateway($this->registry($redis)))->open(new Locker());

        self::assertSame(LockerCommandOutcome::FAILED, $result->outcome);
        self::assertSame('locker_not_wired', $result->error);
        self::assertNull($result->deviceId);
    }

    public function testALockerOfADeviceWithoutCredentialsIsNotOpened(): void
    {
        $redis = $this->createMock(Redis::class);
        $redis->expects(self::never())->method('rPush');
        $locker = WiredLockers::on('device-a');
        $locker->getDevice()?->revokeCredentials(new \DateTimeImmutable());

        $result = (new WebSocketLockerGateway($this->registry($redis)))->open($locker);

        self::assertSame(LockerCommandOutcome::FAILED, $result->outcome);
        self::assertSame('device_without_credentials', $result->error);
    }

    public function testDisconnectAsksTheServerThroughTheControlList(): void
    {
        $redis = $this->createMock(Redis::class);
        $redis->expects(self::once())
            ->method('rPush')
            ->with(PendingCommandRegistry::CONTROL_KEY, '{"action":"disconnect","deviceId":"device-a","reason":"credentials_revoked"}')
            ->willReturn(1);

        (new WebSocketLockerGateway($this->registry($redis)))->disconnect('device-a', 'credentials_revoked');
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
