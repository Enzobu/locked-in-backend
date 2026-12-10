<?php

declare(strict_types=1);

namespace App\Device\Application\OpenLocker;

use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Port\LockerCommandResult;

/**
 * An opening attempt: the action recorded and the answer of the device.
 */
final readonly class LockerOpening
{
    public function __construct(
        public LockerAction $action,
        public LockerCommandResult $result,
    ) {
    }
}
