<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Infrastructure\WebSocket\Server;

use App\Device\Infrastructure\WebSocket\Server\LockerWebSocketDaemon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LockerWebSocketDaemonTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function dsns(): iterable
    {
        yield 'password after a colon' => ['redis://:secret@redis:6379', 'redis://:secret@redis:6379'];
        yield 'symfony lone password' => ['redis://secret@redis:6379/1', 'redis://:secret@redis:6379/1'];
        yield 'user and password' => ['redis://user:secret@redis:6379', 'redis://user:secret@redis:6379'];
        yield 'no password' => ['redis://redis:6379', 'redis://redis:6379'];
    }

    #[DataProvider('dsns')]
    public function testConvertsTheSymfonyDsnForClue(string $dsn, string $expected): void
    {
        self::assertSame($expected, LockerWebSocketDaemon::toClueRedisUri($dsn));
    }

    public function testAnEmptyDsnIsAConfigurationError(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        LockerWebSocketDaemon::toClueRedisUri('');
    }
}
