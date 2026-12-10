<?php

namespace App\Catalog\Infrastructure\Api\Dto;

use App\Catalog\Domain\Entity\LockerBay;

/**
 * Locker bay embedded in a locker: location only.
 */
final class LockerBaySummaryOutput
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $name,
        public readonly ?string $latitude,
        public readonly ?string $longitude,
    ) {
    }

    public static function fromEntity(LockerBay $bay): self
    {
        return new self(
            id: $bay->getId(),
            name: $bay->getName(),
            latitude: $bay->getLatitude(),
            longitude: $bay->getLongitude(),
        );
    }
}
