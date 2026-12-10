<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

/**
 * Decides which device an "identify" message stands for. This is the hook for
 * device authentication (#71): a secret per device can be checked here without
 * touching the rest of the server.
 */
interface DeviceAuthenticator
{
    /**
     * @param array<string, mixed> $identify the decoded "identify" message
     *
     * @return string|null the authenticated device id, null to reject the connection
     */
    public function authenticate(array $identify, DeviceConnection $connection): ?string;
}
