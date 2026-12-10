<?php

namespace App\Catalog\Application\CreateLocker;

final readonly class CreateLockerCommand
{
    public function __construct(
        public int $lockerBayId,
        public int $number,
        public int $specificationId,
        public int $priceCents,
        // The only status set by hand (#72); the others derive from reservations and the device.
        public bool $outOfOrder = false,
    ) {
    }
}
