<?php

namespace App\Identity\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Identity\Domain\Entity\User;
use App\Identity\Infrastructure\Api\Dto\Admin\CreateBackOfficeUserInput;
use App\Identity\Infrastructure\Api\Dto\Admin\UpdateBackOfficeUserInput;
use App\Identity\Infrastructure\Api\Dto\BackOfficeCompanyOutput;
use App\Identity\Infrastructure\Api\Processor\Admin\AdminUserProcessor;
use App\Identity\Infrastructure\Api\Provider\Admin\AdminUserProvider;

/**
 * Back-office account as managed by platform admins (ROLE_ADMIN only).
 */
#[ApiResource(
    shortName: 'AdminUser',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/users',
            security: "is_granted('ROLE_ADMIN')",
            provider: AdminUserProvider::class,
            openapi: new OpenApiOperation(
                summary: 'List back-office users',
                parameters: [
                    new Parameter(name: 'q', in: 'query', description: 'Search on email, first name, last name or company name.', required: false, schema: ['type' => 'string']),
                    new Parameter(name: 'deleted', in: 'query', description: 'true: deactivated accounts only. Default: active accounts only.', required: false, schema: ['type' => 'boolean']),
                ],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Get(
            uriTemplate: '/admin/users/{id}',
            security: "is_granted('ROLE_ADMIN')",
            provider: AdminUserProvider::class,
            openapi: new OpenApiOperation(summary: 'Get a back-office user', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Post(
            uriTemplate: '/admin/users',
            security: "is_granted('ROLE_ADMIN')",
            input: CreateBackOfficeUserInput::class,
            processor: AdminUserProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(summary: 'Create a back-office user', description: 'roles: ROLE_ADMIN (platform wide) and/or ROLE_OPERATOR (company scoped, implied).', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Patch(
            uriTemplate: '/admin/users/{id}',
            security: "is_granted('ROLE_ADMIN')",
            input: UpdateBackOfficeUserInput::class,
            inputFormats: ['json' => ['application/merge-patch+json', 'application/json']],
            read: false,
            processor: AdminUserProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(summary: 'Update a back-office user', description: 'Absent or null fields are left unchanged.', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Post(
            uriTemplate: '/admin/users/{id}/deactivate',
            name: 'api_admin_users_deactivate',
            status: 200,
            security: "is_granted('ROLE_ADMIN')",
            read: false,
            deserialize: false,
            validate: false,
            processor: AdminUserProcessor::class,
            openapi: new OpenApiOperation(summary: 'Deactivate a back-office user', description: 'Soft delete. Refused (409) on your own account. No body.', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Post(
            uriTemplate: '/admin/users/{id}/reactivate',
            name: 'api_admin_users_reactivate',
            status: 200,
            security: "is_granted('ROLE_ADMIN')",
            read: false,
            deserialize: false,
            validate: false,
            processor: AdminUserProcessor::class,
            openapi: new OpenApiOperation(summary: 'Reactivate a back-office user', description: 'No body.', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminUserResource
{
    /**
     * @param list<string> $roles stored roles plus the implied ROLE_OPERATOR
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?string $email = null,
        public readonly ?string $firstname = null,
        public readonly ?string $lastname = null,
        public readonly array $roles = [],
        public readonly ?BackOfficeCompanyOutput $company = null,
        public readonly bool $deleted = false,
        public readonly ?\DateTimeImmutable $deletedAt = null,
        public readonly ?\DateTimeImmutable $createdAt = null,
        public readonly ?\DateTimeImmutable $updatedAt = null,
    ) {
    }

    public static function fromEntity(User $user): self
    {
        // ROLE_USER only exists for the Twig back office (#109): not exposed.
        $roles = array_values(array_filter($user->getRoles(), static fn (string $role) => $role !== 'ROLE_USER'));
        sort($roles);
        $company = $user->getCompany();

        return new self(
            id: $user->getId(),
            email: $user->getEmail(),
            firstname: $user->getFirstname(),
            lastname: $user->getLastname(),
            roles: $roles,
            company: $company !== null ? BackOfficeCompanyOutput::fromEntity($company) : null,
            deleted: $user->isDeleted(),
            deletedAt: $user->getDeletedAt(),
            createdAt: $user->getCreatedAt(),
            updatedAt: $user->getUpdatedAt(),
        );
    }
}
