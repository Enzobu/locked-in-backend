<?php

namespace App\Catalog\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Infrastructure\Api\Dto\Admin\SpecificationInput;
use App\Catalog\Infrastructure\Api\Processor\Admin\SpecificationProcessor;
use App\Catalog\Infrastructure\Api\Provider\Admin\AdminSpecificationProvider;

/**
 * Locker specification (#89): size in centimetres, material, charging socket.
 * Specifications are shared by every company: operators read them all, only
 * platform admins create, change or delete them. A specification in use by a
 * locker cannot be deleted (409).
 */
#[ApiResource(
    shortName: 'AdminSpecification',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/specifications',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminSpecificationProvider::class,
            openapi: new OpenApiOperation(
                summary: 'List the locker specifications',
                parameters: [new Parameter(name: 'q', in: 'query', description: 'Search on the name or the material.', required: false, schema: ['type' => 'string'])],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Get(
            uriTemplate: '/admin/specifications/{id}',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminSpecificationProvider::class,
            openapi: new OpenApiOperation(summary: 'Get a locker specification', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Post(
            uriTemplate: '/admin/specifications',
            security: "is_granted('ROLE_ADMIN')",
            input: SpecificationInput::class,
            processor: SpecificationProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            validationContext: ['groups' => ['Default', 'create']],
            openapi: new OpenApiOperation(summary: 'Create a locker specification', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Patch(
            uriTemplate: '/admin/specifications/{id}',
            security: "is_granted('ROLE_ADMIN')",
            input: SpecificationInput::class,
            inputFormats: ['json' => ['application/merge-patch+json', 'application/json']],
            read: false,
            processor: SpecificationProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(summary: 'Update a locker specification', description: 'Absent or null fields are left unchanged. Every locker using it changes with it.', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Delete(
            uriTemplate: '/admin/specifications/{id}',
            security: "is_granted('ROLE_ADMIN')",
            read: false,
            processor: SpecificationProcessor::class,
            openapi: new OpenApiOperation(summary: 'Delete a locker specification no locker uses', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminSpecificationResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?string $name = null,
        // Inside dimensions, in centimetres.
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly ?int $depth = null,
        public readonly ?string $material = null,
        public readonly bool $rechargeable = false,
        // Number of lockers using it; it can be deleted only at 0.
        public readonly int $lockerCount = 0,
    ) {
    }

    public static function fromEntity(Specification $specification, int $lockerCount): self
    {
        return new self(
            id: $specification->getId(),
            name: $specification->getName(),
            width: $specification->getWidth(),
            height: $specification->getHeight(),
            depth: $specification->getDepth(),
            material: $specification->getMaterial(),
            rechargeable: (bool) $specification->isRechargeable(),
            lockerCount: $lockerCount,
        );
    }
}
