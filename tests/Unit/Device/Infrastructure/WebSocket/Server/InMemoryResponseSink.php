<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Infrastructure\WebSocket\Server;

use App\Device\Infrastructure\WebSocket\Server\ResponseSink;

final class InMemoryResponseSink implements ResponseSink
{
    /** @var array<string, array<string, mixed>> by correlation id */
    public array $published = [];

    public function publish(string $correlationId, array $response): void
    {
        $this->published[$correlationId] = $response;
    }
}
