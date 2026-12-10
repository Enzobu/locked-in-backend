<?php

namespace App\Catalog\Infrastructure\Api\Dto;

use App\Catalog\Domain\Entity\LockerBay;

/**
 * Locker bay embedded in a locker: location, booking rules (#77) and the
 * operating company with its address.
 */
final class LockerBaySummaryOutput
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $name,
        public readonly ?string $latitude,
        public readonly ?string $longitude,
        public readonly ?int $minDuration = null,
        public readonly ?int $maxDuration = null,
        public readonly int $overtimeSurchargePercent = 0,
        public readonly ?CompanySummaryOutput $company = null,
    ) {
    }

    public static function fromEntity(LockerBay $bay): self
    {
        $company = $bay->getCompany();

        return new self(
            id: $bay->getId(),
            name: $bay->getName(),
            latitude: $bay->getLatitude(),
            longitude: $bay->getLongitude(),
            minDuration: $bay->getMinDuration(),
            maxDuration: $bay->getMaxDuration(),
            overtimeSurchargePercent: $bay->getOvertimeSurchargePercent(),
            company: $company !== null ? CompanySummaryOutput::fromEntity($company) : null,
        );
    }
}
