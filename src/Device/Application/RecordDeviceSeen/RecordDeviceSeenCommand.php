<?php

declare(strict_types=1);

namespace App\Device\Application\RecordDeviceSeen;

final readonly class RecordDeviceSeenCommand
{
    public function __construct(
        public string $deviceId,
        public \DateTimeImmutable $seenAt,
    ) {
    }
}
