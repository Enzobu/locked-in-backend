<?php

namespace App\Catalog\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Catalog\Infrastructure\Api\Dto\LockerBaySummaryOutput;
use App\Catalog\Infrastructure\Api\Provider\LockerProvider;

/**
 * Locker as read by the mobile app. Read-only, and without the hardware
 * identifier used by the locker gateway.
 */
#[ApiResource(
    shortName: 'Locker',
    operations: [
        new GetCollection(
            provider: LockerProvider::class,
            openapi: new OpenApiOperation(
                parameters: [
                    new Parameter(
                        name: LockerProvider::LOCKER_BAY_FILTER,
                        in: 'query',
                        description: 'Only return the lockers of this locker bay. Ignored unless it is a positive integer.',
                        required: false,
                        schema: ['type' => 'integer'],
                    ),
                ],
            ),
        ),
        new Get(provider: LockerProvider::class),
    ],
)]
final class LockerResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?int $number = null,
        #[ApiProperty(readableLink: true)]
        public readonly ?SpecificationResource $specification = null,
        public readonly ?int $priceCents = null,
        public readonly ?LockerBaySummaryOutput $lockerBay = null,
        public readonly LockerStatus $status = LockerStatus::AVAILABLE,
        public readonly ?\DateTimeImmutable $lastSeenAt = null,
        public readonly ?\DateTimeImmutable $createdAt = null,
        public readonly ?\DateTimeImmutable $updatedAt = null,
    ) {
    }

    public static function fromEntity(Locker $locker): self
    {
        $specification = $locker->getSpecification();
        $bay = $locker->getLockerBay();

        return new self(
            id: $locker->getId(),
            number: $locker->getNumber(),
            specification: $specification !== null ? SpecificationResource::fromEntity($specification) : null,
            priceCents: $locker->getPriceCents(),
            lockerBay: $bay !== null ? LockerBaySummaryOutput::fromEntity($bay) : null,
            status: $locker->getStatus(),
            lastSeenAt: $locker->getLastSeenAt(),
            createdAt: $locker->getCreatedAt(),
            updatedAt: $locker->getUpdatedAt(),
        );
    }
}
