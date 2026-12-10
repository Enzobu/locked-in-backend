<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Infrastructure\WebSocket;

use App\Device\Infrastructure\WebSocket\CommandEnvelope;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CommandEnvelopeTest extends TestCase
{
    public function testRoundTripsThroughJson(): void
    {
        $envelope = new CommandEnvelope('cid', 'device-a', 1765360805.25, ['type' => 'command', 'action' => 'open', 'locker' => 3], 3);

        $decoded = CommandEnvelope::fromJson($envelope->toJson());

        self::assertEquals($envelope, $decoded);
    }

    public function testTheDeviceOnlyReceivesTheMessageAndTheCorrelationId(): void
    {
        $envelope = new CommandEnvelope('cid', 'device-a', 1.0, ['type' => 'command', 'action' => 'open', 'locker' => 3], 3);

        self::assertSame(
            ['type' => 'command', 'action' => 'open', 'locker' => 3, 'correlationId' => 'cid'],
            $envelope->deviceMessage(),
        );
    }

    public function testExpiry(): void
    {
        $envelope = new CommandEnvelope('cid', 'device-a', 1765360805.5, []);

        self::assertFalse($envelope->isExpiredAt(new \DateTimeImmutable('@1765360805.4')));
        self::assertTrue($envelope->isExpiredAt(new \DateTimeImmutable('@1765360805.5')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidEnvelopes(): iterable
    {
        yield 'not json' => ['{'];
        yield 'not an object' => ['"x"'];
        yield 'no correlation id' => ['{"deviceId":"d","expiresAt":1,"message":{}}'];
        yield 'empty device id' => ['{"correlationId":"c","deviceId":"","expiresAt":1,"message":{}}'];
        yield 'no expiry' => ['{"correlationId":"c","deviceId":"d","message":{}}'];
        yield 'message not an object' => ['{"correlationId":"c","deviceId":"d","expiresAt":1,"message":"open"}'];
        yield 'locker id not an int' => ['{"correlationId":"c","deviceId":"d","expiresAt":1,"message":{},"lockerId":"3"}'];
    }

    #[DataProvider('invalidEnvelopes')]
    public function testRejectsInvalidEnvelopes(string $json): void
    {
        $this->expectException(\InvalidArgumentException::class);

        CommandEnvelope::fromJson($json);
    }
}
