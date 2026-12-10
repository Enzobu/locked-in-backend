<?php

namespace App\Catalog\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Infrastructure\Api\Dto\CompanySummaryOutput;
use App\Catalog\Infrastructure\Api\Dto\LockerBayAddressOutput;
use App\Catalog\Infrastructure\Api\Dto\LockerBaySizeOutput;
use App\Catalog\Infrastructure\Api\Dto\LockerStockOutput;
use App\Catalog\Infrastructure\Api\LockerBaySearchFilters as F;
use App\Catalog\Infrastructure\Api\Provider\LockerBayProvider;

/**
 * Locker bay as read by the mobile app, with its stock of lockers (#94): how
 * many, how many can be booked, price range, sizes. Read-only: bays are
 * managed from the admin API. The owning company is reduced to its public
 * identity; the address is the bay's own, not the company's head office.
 */
#[ApiResource(
    shortName: 'LockerBay',
    operations: [
        new GetCollection(
            provider: LockerBayProvider::class,
            paginationItemsPerPage: self::ITEMS_PER_PAGE,
            paginationClientItemsPerPage: true,
            paginationMaximumItemsPerPage: self::MAXIMUM_ITEMS_PER_PAGE,
            openapi: new OpenApiOperation(
                summary: 'Search the locker bays',
                description: 'Bays with at least one locker matching the size filters, with their stock over the time window (now when startsAt and endsAt are absent). Sorted by distance when latitude and longitude are given, by name otherwise. '
                    .self::ITEMS_PER_PAGE.' bays per page by default, `itemsPerPage` capped at '.self::MAXIMUM_ITEMS_PER_PAGE.'.',
                parameters: [
                    new Parameter(name: F::TEXT, in: 'query', description: 'Text search on the bay name, company name, street, postal code and city.', required: false, schema: ['type' => 'string']),
                    new Parameter(name: F::CITY, in: 'query', description: 'Only the bays in this city (exact name, case-insensitive).', required: false, schema: ['type' => 'string']),
                    new Parameter(name: F::LATITUDE, in: 'query', description: 'With longitude: only the bays within `radius` km of this point, nearest first, with their distanceKm.', required: false, schema: ['type' => 'number']),
                    new Parameter(name: F::LONGITUDE, in: 'query', description: 'See latitude.', required: false, schema: ['type' => 'number']),
                    new Parameter(name: F::RADIUS, in: 'query', description: 'Search radius in km: 10 by default, at most 100.', required: false, schema: ['type' => 'number']),
                    new Parameter(name: F::SPECIFICATION, in: 'query', description: F::SPECIFICATION_DESCRIPTION, required: false, schema: ['type' => 'integer']),
                    new Parameter(name: F::RECHARGEABLE, in: 'query', description: F::RECHARGEABLE_DESCRIPTION, required: false, schema: ['type' => 'boolean']),
                    new Parameter(name: F::AVAILABLE, in: 'query', description: 'true: only the bays with at least one available locker over the window.', required: false, schema: ['type' => 'boolean']),
                    new Parameter(name: F::STARTS_AT, in: 'query', description: F::STARTS_AT_DESCRIPTION.' Given with endsAt; without both, the stock is computed for now.', required: false, schema: ['type' => 'string', 'format' => 'date-time']),
                    new Parameter(name: F::ENDS_AT, in: 'query', description: F::ENDS_AT_DESCRIPTION, required: false, schema: ['type' => 'string', 'format' => 'date-time']),
                ],
            ),
        ),
        new Get(
            provider: LockerBayProvider::class,
            openapi: new OpenApiOperation(
                summary: 'Get a locker bay with its stock',
                description: 'Same stock as the search, over the time window (now when startsAt and endsAt are absent). A bay without locker is returned with empty stock.',
                parameters: [
                    new Parameter(name: F::SPECIFICATION, in: 'query', description: F::SPECIFICATION_DESCRIPTION, required: false, schema: ['type' => 'integer']),
                    new Parameter(name: F::RECHARGEABLE, in: 'query', description: F::RECHARGEABLE_DESCRIPTION, required: false, schema: ['type' => 'boolean']),
                    new Parameter(name: F::STARTS_AT, in: 'query', description: F::STARTS_AT_DESCRIPTION.' Given with endsAt; without both, the stock is computed for now.', required: false, schema: ['type' => 'string', 'format' => 'date-time']),
                    new Parameter(name: F::ENDS_AT, in: 'query', description: F::ENDS_AT_DESCRIPTION, required: false, schema: ['type' => 'string', 'format' => 'date-time']),
                ],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class LockerBayResource
{
    public const ITEMS_PER_PAGE = 30;
    public const MAXIMUM_ITEMS_PER_PAGE = 100;

    /**
     * @param list<LockerBaySizeOutput> $sizes
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?string $name = null,
        public readonly ?string $latitude = null,
        public readonly ?string $longitude = null,
        public readonly ?LockerBayAddressOutput $address = null,
        public readonly ?CompanySummaryOutput $company = null,
        public readonly ?int $maxDuration = null,
        public readonly ?int $minDuration = null,
        public readonly int $overtimeSurchargePercent = 0,
        /** Kilometres from the searched point, null without a geographic search. */
        public readonly ?float $distanceKm = null,
        public readonly ?LockerStockOutput $lockers = null,
        public readonly array $sizes = [],
        public readonly ?\DateTimeImmutable $createdAt = null,
        public readonly ?\DateTimeImmutable $updatedAt = null,
    ) {
    }

    /**
     * @param list<LockerBaySizeOutput> $sizes
     */
    public static function fromEntity(LockerBay $bay, LockerStockOutput $lockers, array $sizes = [], ?float $distanceKm = null): self
    {
        $company = $bay->getCompany();

        return new self(
            id: $bay->getId(),
            name: $bay->getName(),
            latitude: $bay->getLatitude(),
            longitude: $bay->getLongitude(),
            address: LockerBayAddressOutput::fromAddress($bay->getAddress()),
            company: $company !== null ? CompanySummaryOutput::fromEntity($company) : null,
            maxDuration: $bay->getMaxDuration(),
            minDuration: $bay->getMinDuration(),
            overtimeSurchargePercent: $bay->getOvertimeSurchargePercent(),
            distanceKm: $distanceKm,
            lockers: $lockers,
            sizes: $sizes,
            createdAt: $bay->getCreatedAt(),
            updatedAt: $bay->getUpdatedAt(),
        );
    }
}
