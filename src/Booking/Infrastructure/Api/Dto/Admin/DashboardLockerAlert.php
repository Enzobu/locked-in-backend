<?php

namespace App\Booking\Infrastructure\Api\Dto\Admin;

use App\Catalog\Domain\Entity\Locker;

/**
 * An offline or out-of-order locker.
 */
final class DashboardLockerAlert
{
    public function __construct(
        public readonly AdminLockerReference $locker,
        public readonly ?\DateTimeImmutable $lastSeenAt,
        public readonly ?\DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromEntity(Locker $locker): self
    {
        return new self(AdminLockerReference::fromEntity($locker), $locker->getLastSeenAt(), $locker->getUpdatedAt());
    }
}
