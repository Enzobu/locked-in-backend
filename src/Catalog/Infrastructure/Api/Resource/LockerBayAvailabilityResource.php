<?php

namespace App\Catalog\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Catalog\Infrastructure\Api\Dto\LockerAvailabilityOutput;
use App\Catalog\Infrastructure\Api\LockerBaySearchFilters as F;
use App\Catalog\Infrastructure\Api\Provider\LockerBayAvailabilityProvider;

/**
 * Which lockers of a bay can be booked over a time window (#94), with the
 * booking rules of #73: window, locker in service, duration within the bay
 * bounds, no overlapping reservation. A snapshot: the booking checks again.
 */
#[ApiResource(
    shortName: 'LockerBayAvailability',
    operations: [
        new Get(
            uriTemplate: '/locker_bays/{id}/availability',
            provider: LockerBayAvailabilityProvider::class,
            openapi: new OpenApiOperation(
                summary: 'Availability of the lockers of a bay over a time window',
                description: 'Every locker of the bay (optionally of one size), by number, with available and, when it cannot be booked, unavailableReason: booked, out_of_service or duration_not_allowed. 422 when the window is missing or invalid.',
                parameters: [
                    new Parameter(name: F::STARTS_AT, in: 'query', description: F::STARTS_AT_DESCRIPTION, required: true, schema: ['type' => 'string', 'format' => 'date-time']),
                    new Parameter(name: F::ENDS_AT, in: 'query', description: F::ENDS_AT_DESCRIPTION, required: true, schema: ['type' => 'string', 'format' => 'date-time']),
                    new Parameter(name: F::SPECIFICATION, in: 'query', description: F::SPECIFICATION_DESCRIPTION, required: false, schema: ['type' => 'integer']),
                    new Parameter(name: F::RECHARGEABLE, in: 'query', description: F::RECHARGEABLE_DESCRIPTION, required: false, schema: ['type' => 'boolean']),
                ],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class LockerBayAvailabilityResource
{
    /**
     * @param list<LockerAvailabilityOutput> $lockers
     */
    public function __construct(
        /** Id of the locker bay. */
        #[ApiProperty(identifier: true)]
        public readonly int $id,
        public readonly \DateTimeImmutable $startsAt,
        public readonly \DateTimeImmutable $endsAt,
        public readonly int $durationMinutes,
        /** False when the bay does not accept this duration: no locker is then available. */
        public readonly bool $durationAllowed,
        public readonly int $availableLockers,
        public readonly array $lockers,
    ) {
    }
}
