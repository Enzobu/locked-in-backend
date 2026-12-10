<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Infrastructure\WebSocket\Server;

use App\Device\Infrastructure\WebSocket\Server\DeclaredDeviceAuthenticator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeclaredDeviceAuthenticatorTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>, ?string}>
     */
    public static function identifyMessages(): iterable
    {
        yield 'simple id' => [['deviceId' => 'locker-board-01'], 'locker-board-01'];
        yield 'mac address' => [['deviceId' => 'AA:BB:CC:DD:EE:FF'], 'AA:BB:CC:DD:EE:FF'];
        yield 'missing' => [[], null];
        yield 'empty' => [['deviceId' => ''], null];
        yield 'not a string' => [['deviceId' => 12], null];
        yield 'spaces' => [['deviceId' => 'board 1'], null];
        yield 'too long' => [['deviceId' => str_repeat('a', 101)], null];
    }

    /**
     * @param array<string, mixed> $identify
     */
    #[DataProvider('identifyMessages')]
    public function testAcceptsOnlyWellFormedDeviceIds(array $identify, ?string $expected): void
    {
        self::assertSame($expected, (new DeclaredDeviceAuthenticator())->authenticate($identify, new FakeDeviceConnection(1)));
    }
}
