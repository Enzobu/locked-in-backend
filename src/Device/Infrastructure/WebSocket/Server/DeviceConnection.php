<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

/**
 * One WebSocket connection, as seen by the LockerHub. Implemented over
 * ReactPHP streams in production and by a fake in the unit tests.
 */
interface DeviceConnection
{
    /**
     * Unique id of the connection within the server process.
     */
    public function id(): int;

    public function remoteAddress(): ?string;

    /**
     * Sends a JSON text frame.
     *
     * @param array<string, mixed> $message
     */
    public function send(array $message): void;

    /**
     * Sends a close frame and ends the connection.
     */
    public function close(int $code, string $reason): void;
}
