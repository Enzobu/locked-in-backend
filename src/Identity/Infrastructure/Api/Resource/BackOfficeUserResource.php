<?php

namespace App\Identity\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Identity\Domain\Entity\User;
use App\Identity\Infrastructure\Api\Dto\BackOfficeCompanyOutput;
use App\Identity\Infrastructure\Api\Provider\CurrentBackOfficeUserProvider;

/**
 * Back-office account as exposed by the admin API. The User entity is never
 * serialized directly.
 */
#[ApiResource(
    shortName: 'BackOfficeUser',
    operations: [
        new Get(
            uriTemplate: '/admin/me',
            name: 'api_admin_me',
            security: "is_granted('ROLE_OPERATOR')",
            provider: CurrentBackOfficeUserProvider::class,
            openapi: new OpenApiOperation(
                summary: 'Get current authenticated back-office user',
                description: 'Returns the identity, effective roles (role hierarchy applied) and company of the back-office user associated with the admin JWT token.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
    ],
    outputFormats: ['json' => ['application/json'], 'jsonld' => ['application/ld+json']],
    normalizationContext: ['skip_null_values' => false],
)]
final class BackOfficeUserResource
{
    /**
     * @param list<string> $roles effective roles, role hierarchy included
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?string $email = null,
        public readonly ?string $firstname = null,
        public readonly ?string $lastname = null,
        public readonly array $roles = [],
        public readonly ?BackOfficeCompanyOutput $company = null,
    ) {
    }

    /**
     * @param list<string> $effectiveRoles
     */
    public static function fromEntity(User $user, array $effectiveRoles): self
    {
        $company = $user->getCompany();

        return new self(
            id: $user->getId(),
            email: $user->getEmail(),
            firstname: $user->getFirstname(),
            lastname: $user->getLastname(),
            roles: $effectiveRoles,
            company: $company !== null ? BackOfficeCompanyOutput::fromEntity($company) : null,
        );
    }
}
