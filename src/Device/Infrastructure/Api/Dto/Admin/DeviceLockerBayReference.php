<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Dto\Admin;

use App\Catalog\Domain\Entity\LockerBay;

/**
 * Bay a locker device is installed in.
 */
final class DeviceLockerBayReference
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $name,
    ) {
    }

    public static function fromEntity(LockerBay $lockerBay): self
    {
        return new self($lockerBay->getId(), $lockerBay->getName());
    }
}
