<?php

namespace App\Booking\Infrastructure\Api\Dto;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;

/**
 * Locker embedded in a reservation (#77). Same shape as GET /api/lockers/{id},
 * so the mobile app does not need a request per reservation. Built from the
 * Catalog entities (Domain), never from Catalog's API resources (rule 3).
 * No hardware or device identifier.
 */
final class ReservedLockerOutput
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?int $number,
        public readonly ?ReservedLockerSpecificationOutput $specification,
        public readonly ?int $priceCents,
        public readonly ?ReservedLockerBayOutput $lockerBay,
        public readonly LockerStatus $status,
        public readonly ?\DateTimeImmutable $lastSeenAt,
        public readonly ?\DateTimeImmutable $createdAt,
        public readonly ?\DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromEntity(Locker $locker): self
    {
        $specification = $locker->getSpecification();
        $bay = $locker->getLockerBay();

        return new self(
            id: $locker->getId(),
            number: $locker->getNumber(),
            specification: $specification !== null ? ReservedLockerSpecificationOutput::fromEntity($specification) : null,
            priceCents: $locker->getPriceCents(),
            lockerBay: $bay !== null ? ReservedLockerBayOutput::fromEntity($bay) : null,
            status: $locker->getStatus(),
            lastSeenAt: $locker->getLastSeenAt(),
            createdAt: $locker->getCreatedAt(),
            updatedAt: $locker->getUpdatedAt(),
        );
    }
}
