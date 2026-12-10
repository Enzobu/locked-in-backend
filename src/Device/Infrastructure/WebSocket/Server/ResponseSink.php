<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

/**
 * Where the server hands a device answer back to the API process waiting for
 * it (PendingCommandRegistry).
 */
interface ResponseSink
{
    /**
     * @param array<string, mixed> $response
     */
    public function publish(string $correlationId, array $response): void;
}
