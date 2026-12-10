<?php

namespace App\Catalog\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Infrastructure\Api\Dto\CompanySummaryOutput;
use App\Catalog\Infrastructure\Api\Provider\LockerBayProvider;

/**
 * Locker bay as read by the mobile app. Read-only: bays are managed from the
 * back office. The owning company is reduced to its public identity.
 */
#[ApiResource(
    shortName: 'LockerBay',
    operations: [
        new GetCollection(provider: LockerBayProvider::class),
        new Get(provider: LockerBayProvider::class),
    ],
)]
final class LockerBayResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?string $name = null,
        public readonly ?string $latitude = null,
        public readonly ?string $longitude = null,
        public readonly ?CompanySummaryOutput $company = null,
        public readonly ?int $maxDuration = null,
        public readonly ?int $minDuration = null,
        public readonly int $overtimeSurchargePercent = 0,
        public readonly ?\DateTimeImmutable $createdAt = null,
        public readonly ?\DateTimeImmutable $updatedAt = null,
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
            company: $company !== null ? CompanySummaryOutput::fromEntity($company) : null,
            maxDuration: $bay->getMaxDuration(),
            minDuration: $bay->getMinDuration(),
            overtimeSurchargePercent: $bay->getOvertimeSurchargePercent(),
            createdAt: $bay->getCreatedAt(),
            updatedAt: $bay->getUpdatedAt(),
        );
    }
}
