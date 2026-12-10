<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Dto\Admin;

use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Enum\DoorState;

/**
 * One door of a board (#89): its channel, and the locker wired to it (null
 * when the channel is free) with the last state of the door.
 */
final class DeviceDoorOutput
{
    public function __construct(
        public readonly int $channel,
        public readonly ?int $lockerId,
        public readonly ?int $lockerNumber,
        public readonly ?DoorState $doorState,
        public readonly ?\DateTimeImmutable $doorStateChangedAt,
    ) {
    }

    public static function free(int $channel): self
    {
        return new self($channel, null, null, null, null);
    }

    public static function wired(int $channel, Locker $locker): self
    {
        return new self($channel, $locker->getId(), $locker->getNumber(), $locker->getDoorState(), $locker->getDoorStateChangedAt());
    }
}
