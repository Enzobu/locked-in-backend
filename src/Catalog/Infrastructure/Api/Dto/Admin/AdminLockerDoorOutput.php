<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Catalog\Domain\Entity\Locker;

/**
 * Door of a locker in the admin API: the board driving it and the door index
 * on the board (#70).
 */
final class AdminLockerDoorOutput
{
    public function __construct(
        public readonly int $deviceId,
        public readonly string $deviceIdentifier,
        public readonly int $channel,
    ) {
    }

    public static function fromEntity(Locker $locker): ?self
    {
        $device = $locker->getDevice();
        $channel = $locker->getChannel();

        return $device !== null && $channel !== null
            ? new self((int) $device->getId(), $device->getIdentifier(), $channel)
            : null;
    }
}
