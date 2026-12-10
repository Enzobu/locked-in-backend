<?php

declare(strict_types=1);

namespace App\Device\Application\UpdateLockerDevice;

/**
 * Partial update of a board (#89): a null field is left unchanged. The
 * identifier is not editable: it is flashed in the board with its secret,
 * register a new device instead.
 */
final readonly class UpdateLockerDeviceCommand
{
    public function __construct(
        public ?int $channelCount = null,
        public ?int $lockerBayId = null,
    ) {
    }
}
