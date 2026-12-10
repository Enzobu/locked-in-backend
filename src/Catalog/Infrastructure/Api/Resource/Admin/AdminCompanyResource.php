<?php

namespace App\Catalog\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Catalog\Domain\Entity\Company;
use App\Catalog\Infrastructure\Api\Dto\Admin\CreateCompanyInput;
use App\Catalog\Infrastructure\Api\Dto\Admin\UpdateCompanyInput;
use App\Catalog\Infrastructure\Api\Dto\CompanyAddressOutput;
use App\Catalog\Infrastructure\Api\Processor\Admin\CreateCompanyProcessor;
use App\Catalog\Infrastructure\Api\Processor\Admin\UpdateCompanyProcessor;
use App\Catalog\Infrastructure\Api\Provider\Admin\AdminCompanyProvider;

/**
 * Company as managed in the admin API. Platform admins only (ROLE_ADMIN).
 */
#[ApiResource(
    shortName: 'AdminCompany',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/companies',
            security: "is_granted('ROLE_ADMIN')",
            provider: AdminCompanyProvider::class,
            openapi: new OpenApiOperation(
                summary: 'List companies',
                parameters: [new Parameter(name: 'q', in: 'query', description: 'Search on name, SIREN or SIRET.', required: false, schema: ['type' => 'string'])],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Get(
            uriTemplate: '/admin/companies/{id}',
            security: "is_granted('ROLE_ADMIN')",
            provider: AdminCompanyProvider::class,
            openapi: new OpenApiOperation(summary: 'Get a company', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Post(
            uriTemplate: '/admin/companies',
            security: "is_granted('ROLE_ADMIN')",
            input: CreateCompanyInput::class,
            processor: CreateCompanyProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(summary: 'Create a company', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Patch(
            uriTemplate: '/admin/companies/{id}',
            security: "is_granted('ROLE_ADMIN')",
            input: UpdateCompanyInput::class,
            inputFormats: ['json' => ['application/merge-patch+json', 'application/json']],
            read: false,
            processor: UpdateCompanyProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(summary: 'Update a company', description: 'Absent or null fields are left unchanged; an address overwrites the current one.', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminCompanyResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?string $name = null,
        public readonly ?string $siret = null,
        public readonly ?string $siren = null,
        public readonly ?string $ape = null,
        public readonly ?string $juridicForm = null,
        public readonly ?string $phone = null,
        public readonly ?CompanyAddressOutput $address = null,
        public readonly int $lockerBayCount = 0,
        public readonly ?\DateTimeImmutable $createdAt = null,
        public readonly ?\DateTimeImmutable $updatedAt = null,
    ) {
    }

    public static function fromEntity(Company $company): self
    {
        $address = $company->getAddress();

        return new self(
            id: $company->getId(),
            name: $company->getName(),
            siret: $company->getSiret(),
            siren: $company->getSiren(),
            ape: $company->getApe(),
            juridicForm: $company->getJuridicForm(),
            phone: $company->getPhone(),
            address: $address !== null ? CompanyAddressOutput::fromEntity($address) : null,
            lockerBayCount: $company->getLockerBays()->count(),
            createdAt: $company->getCreatedAt(),
            updatedAt: $company->getUpdatedAt(),
        );
    }
}
