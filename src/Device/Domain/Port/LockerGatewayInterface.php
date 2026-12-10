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
    /**
     * Sends an "open" command to the device driving the locker and waits for its answer.
     * A device that does not answer is reported as LockerCommandOutcome::TIMEOUT,
     * not as an exception.
     */
    public function open(Locker $locker): LockerCommandResult;
}
