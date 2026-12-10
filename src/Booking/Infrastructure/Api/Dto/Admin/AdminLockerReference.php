<?php

namespace App\Booking\Infrastructure\Api\Dto\Admin;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;

/**
 * Locker embedded in an admin reservation or in the dashboard.
 */
final class AdminLockerReference
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?int $number,
        public readonly ?LockerStatus $status,
        public readonly ?int $lockerBayId,
        public readonly ?string $lockerBayName,
    ) {
    }

    public static function fromEntity(Locker $locker): self
    {
        $lockerBay = $locker->getLockerBay();

        return new self($locker->getId(), $locker->getNumber(), $locker->getStatus(), $lockerBay?->getId(), $lockerBay?->getName());
    }
}
