<?php

namespace App\Catalog\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Infrastructure\Api\Dto\Admin\AdminCompanyReference;
use App\Catalog\Infrastructure\Api\Dto\Admin\CreateLockerBayInput;
use App\Catalog\Infrastructure\Api\Dto\Admin\LockerBaySettingsInput;
use App\Catalog\Infrastructure\Api\Dto\Admin\BayDevicesOutput;
use App\Catalog\Infrastructure\Api\Dto\Admin\LockerCountsOutput;
use App\Catalog\Infrastructure\Api\Dto\Admin\UpdateLockerBayInput;
use App\Catalog\Infrastructure\Api\Dto\LockerBayAddressOutput;
use App\Catalog\Infrastructure\Api\Processor\Admin\ChangeLockerBaySettingsProcessor;
use App\Catalog\Infrastructure\Api\Processor\Admin\CreateLockerBayProcessor;
use App\Catalog\Infrastructure\Api\Processor\Admin\UpdateLockerBayProcessor;
use App\Catalog\Infrastructure\Api\Provider\Admin\AdminLockerBayProvider;

/**
 * Locker bay as managed in the admin API. Operators see and configure the bays
 * of their company; creating, renaming or moving a bay is for platform admins.
 */
#[ApiResource(
    shortName: 'AdminLockerBay',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/locker-bays',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminLockerBayProvider::class,
            openapi: new OpenApiOperation(
                summary: 'List the locker bays in scope',
                parameters: [
                    new Parameter(name: 'q', in: 'query', description: 'Search on bay or company name.', required: false, schema: ['type' => 'string']),
                    new Parameter(name: 'companyId', in: 'query', description: 'Only the bays of this company.', required: false, schema: ['type' => 'integer']),
                ],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Get(
            uriTemplate: '/admin/locker-bays/{id}',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminLockerBayProvider::class,
            openapi: new OpenApiOperation(summary: 'Get a locker bay in scope', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Post(
            uriTemplate: '/admin/locker-bays',
            security: "is_granted('ROLE_ADMIN')",
            input: CreateLockerBayInput::class,
            processor: CreateLockerBayProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(summary: 'Create a locker bay', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Patch(
            uriTemplate: '/admin/locker-bays/{id}',
            security: "is_granted('ROLE_ADMIN')",
            input: UpdateLockerBayInput::class,
            inputFormats: ['json' => ['application/merge-patch+json', 'application/json']],
            read: false,
            processor: UpdateLockerBayProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(summary: 'Rename or move a locker bay', description: 'Absent or null fields are left unchanged; address replaces the whole address. Durations and surcharge: PUT /admin/locker-bays/{id}/settings.', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Put(
            uriTemplate: '/admin/locker-bays/{id}/settings',
            name: 'api_admin_locker_bays_settings',
            security: "is_granted('ROLE_OPERATOR')",
            input: LockerBaySettingsInput::class,
            read: false,
            processor: ChangeLockerBaySettingsProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(summary: 'Set the booking durations and overtime surcharge of a locker bay in scope', description: 'Replaces the three settings; a null duration means no limit.', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminLockerBayResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?string $name = null,
        public readonly ?string $latitude = null,
        public readonly ?string $longitude = null,
        public readonly ?LockerBayAddressOutput $address = null,
        public readonly ?AdminCompanyReference $company = null,
        public readonly ?int $minDuration = null,
        public readonly ?int $maxDuration = null,
        public readonly int $overtimeSurchargePercent = 0,
        public readonly ?LockerCountsOutput $lockers = null,
        // Boards of the bay and their presence (#89).
        public readonly ?BayDevicesOutput $devices = null,
        public readonly ?\DateTimeImmutable $createdAt = null,
        public readonly ?\DateTimeImmutable $updatedAt = null,
    ) {
    }

    public static function fromEntity(LockerBay $lockerBay, ?BayDevicesOutput $devices = null): self
    {
        $company = $lockerBay->getCompany();

        return new self(
            id: $lockerBay->getId(),
            name: $lockerBay->getName(),
            latitude: $lockerBay->getLatitude(),
            longitude: $lockerBay->getLongitude(),
            address: LockerBayAddressOutput::fromAddress($lockerBay->getAddress()),
            company: $company !== null ? AdminCompanyReference::fromEntity($company) : null,
            minDuration: $lockerBay->getMinDuration(),
            maxDuration: $lockerBay->getMaxDuration(),
            overtimeSurchargePercent: $lockerBay->getOvertimeSurchargePercent(),
            lockers: LockerCountsOutput::fromLockers($lockerBay->getLockers()),
            devices: $devices ?? new BayDevicesOutput(),
            createdAt: $lockerBay->getCreatedAt(),
            updatedAt: $lockerBay->getUpdatedAt(),
        );
    }
}
