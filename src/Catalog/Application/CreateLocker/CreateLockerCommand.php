<?php

namespace App\Catalog\Application\CreateLocker;

use App\Catalog\Domain\Enum\LockerStatus;

final readonly class CreateLockerCommand
{
    public function __construct(
        public int $lockerBayId,
        public int $number,
        public int $specificationId,
        public int $priceCents,
        public ?string $hardwareId = null,
        public LockerStatus $status = LockerStatus::AVAILABLE,
    ) {
    }
}
