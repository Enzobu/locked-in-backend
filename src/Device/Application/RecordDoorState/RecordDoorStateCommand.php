<?php

declare(strict_types=1);

namespace App\Device\Application\RecordDoorState;

use App\Device\Domain\Enum\DoorState;

final readonly class RecordDoorStateCommand
{
    public function __construct(
        public string $deviceId,
        public int $channel,
        public DoorState $state,
        public \DateTimeImmutable $at,
    ) {
    }
}
