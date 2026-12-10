<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Infrastructure\WebSocket\Server;

use App\Device\Infrastructure\WebSocket\Server\WebSocketServer;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WebSocketServerTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, string>, bool}>
     */
    public static function forwardedProtocols(): iterable
    {
        yield 'through the proxy over TLS' => [['X-Forwarded-Proto' => 'https'], true];
        yield 'upper case' => [['X-Forwarded-Proto' => 'HTTPS'], true];
        yield 'first of several proxies' => [['X-Forwarded-Proto' => 'https, http'], true];
        yield 'plain ws through the proxy' => [['X-Forwarded-Proto' => 'http'], false];
        yield 'not through the proxy' => [[], false];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('forwardedProtocols')]
    public function testOnlyAnUpgradeReceivedOverTlsByTheProxyCountsAsTls(array $headers, bool $expected): void
    {
        self::assertSame($expected, WebSocketServer::cameOverTls(new ServerRequest('GET', '/', $headers)));
    }
}
