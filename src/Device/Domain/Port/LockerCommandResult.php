<?php

declare(strict_types=1);

namespace App\Device\Domain\Port;

use App\Device\Domain\Enum\LockerCommandOutcome;

/**
 * What the locker gateway reports after a command.
 */
final class LockerCommandResult
{
    public function __construct(
        public readonly LockerCommandOutcome $outcome,
        // Device the command was sent to, null when the locker has no door wired.
        public readonly ?string $deviceId,
        // Error code (reported by the device, or "timeout", "device_offline", "locker_not_wired"…), null on success.
        public readonly ?string $error = null,
    ) {
    }

    public function isSuccessful(): bool
    {
        return $this->outcome->isSuccessful();
    }
}
