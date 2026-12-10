<?php

namespace App\Booking\Infrastructure\Api\Dto;

use App\Catalog\Domain\Entity\LockerBay;

/**
 * Bay of the locker embedded in a reservation: location and address (#94),
 * booking rules and operating company.
 */
final class ReservedLockerBayOutput
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $name,
        public readonly ?string $latitude,
        public readonly ?string $longitude,
        public readonly ?ReservedLockerBayAddressOutput $address,
        public readonly ?int $minDuration,
        public readonly ?int $maxDuration,
        public readonly int $overtimeSurchargePercent,
        public readonly ?ReservedLockerCompanyOutput $company,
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
            address: ReservedLockerBayAddressOutput::fromAddress($bay->getAddress()),
            minDuration: $bay->getMinDuration(),
            maxDuration: $bay->getMaxDuration(),
            overtimeSurchargePercent: $bay->getOvertimeSurchargePercent(),
            company: $company !== null ? ReservedLockerCompanyOutput::fromEntity($company) : null,
        );
    }
}
