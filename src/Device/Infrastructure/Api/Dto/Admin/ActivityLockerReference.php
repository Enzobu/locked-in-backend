<?php

namespace App\Device\Infrastructure\Api\Dto\Admin;

use App\Catalog\Domain\Entity\Locker;

/**
 * Locker embedded in an admin locker action or event.
 */
final class ActivityLockerReference
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?int $number,
        public readonly ?int $lockerBayId,
        public readonly ?string $lockerBayName,
    ) {
    }

    public static function fromEntity(Locker $locker): self
    {
        $lockerBay = $locker->getLockerBay();

        return new self($locker->getId(), $locker->getNumber(), $lockerBay?->getId(), $lockerBay?->getName());
    }
}
