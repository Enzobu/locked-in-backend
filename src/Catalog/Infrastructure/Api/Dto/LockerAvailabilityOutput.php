<?php

namespace App\Catalog\Infrastructure\Api\Dto;

use ApiPlatform\Metadata\ApiProperty;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerUnavailability;
use App\Catalog\Infrastructure\Api\Resource\SpecificationResource;

/**
 * A locker of a bay and whether it can be booked over the requested window (#94).
 */
final class LockerAvailabilityOutput
{
    public function __construct(
        public readonly int $id,
        public readonly ?int $number,
        #[ApiProperty(readableLink: true)]
        public readonly ?SpecificationResource $specification,
        public readonly ?int $priceCents,
        public readonly bool $available,
        /** Why it cannot be booked: booked, out_of_service or duration_not_allowed; null when available. */
        public readonly ?LockerUnavailability $unavailableReason,
    ) {
    }

    public static function fromLocker(Locker $locker, ?LockerUnavailability $unavailability): self
    {
        $specification = $locker->getSpecification();

        return new self(
            id: (int) $locker->getId(),
            number: $locker->getNumber(),
            specification: $specification !== null ? SpecificationResource::fromEntity($specification) : null,
            priceCents: $locker->getPriceCents(),
            available: $unavailability === null,
            unavailableReason: $unavailability,
        );
    }
}
