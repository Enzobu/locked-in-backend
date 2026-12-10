<?php

declare(strict_types=1);

namespace App\Device\Domain\Port;

use App\Catalog\Domain\Entity\Locker;

/**
 * Port to the physical lockers. Implemented in Infrastructure (WebSocket
 * gateway); the use cases only see business outcomes.
 */
interface LockerGatewayInterface
{
    public const DISCONNECT_SECRET_ROTATED = 'secret_rotated';
    public const DISCONNECT_CREDENTIALS_REVOKED = 'credentials_revoked';
    public const DISCONNECT_DEVICE_DELETED = 'device_deleted';

    /**
     * Sends an "open" command to the device driving the locker and waits for its answer.
     * A device that does not answer is reported as LockerCommandOutcome::TIMEOUT,
     * not as an exception.
     */
    public function open(Locker $locker): LockerCommandResult;

    /**
     * Closes the connection of the device, if it is connected (its secret
     * changed, #71). Does not wait.
     */
    public function disconnect(string $deviceIdentifier, string $reason): void;
}
