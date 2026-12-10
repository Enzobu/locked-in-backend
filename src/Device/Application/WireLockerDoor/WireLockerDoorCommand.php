<?php

declare(strict_types=1);

namespace App\Device\Application\WireLockerDoor;

/**
 * Both null: the locker is unwired (it can no longer be opened).
 */
final readonly class WireLockerDoorCommand
{
    public function __construct(
        public ?int $deviceId,
        public ?int $channel,
    ) {
        if (($deviceId === null) !== ($channel === null)) {
            throw new \InvalidArgumentException('A door is a device and a channel, or neither.');
        }
    }
}
