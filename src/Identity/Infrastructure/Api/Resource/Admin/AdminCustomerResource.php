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
use App\Identity\Domain\Entity\Customer;
use App\Identity\Infrastructure\Api\Dto\AddressOutput;
use App\Identity\Infrastructure\Api\Dto\Admin\AdminUpdateCustomerInput;
use App\Identity\Infrastructure\Api\Processor\Admin\AdminCustomerProcessor;
use App\Identity\Infrastructure\Api\Provider\Admin\AdminCustomerProvider;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;

/**
 * Customer account as seen by the back office (#61): operators read the
 * customers who booked a locker of their company; only platform admins edit,
 * deactivate or reactivate an account. An anonymized account (#66) can no
 * longer be edited nor reactivated (409).
 */
#[ApiResource(
    shortName: 'AdminCustomer',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/customers',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminCustomerProvider::class,
            openapi: new OpenApiOperation(
                summary: 'List the customers in scope',
                description: 'Platform admins see every customer; operators see the customers who booked a locker of their company.',
                parameters: [
                    new Parameter(name: 'q', in: 'query', description: 'Search on email, first name, last name or city.', required: false, schema: ['type' => 'string']),
                    new Parameter(name: 'deleted', in: 'query', description: 'true: deactivated accounts only. Default: active accounts only.', required: false, schema: ['type' => 'boolean']),
                ],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Get(
            uriTemplate: '/admin/customers/{id}',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminCustomerProvider::class,
            openapi: new OpenApiOperation(summary: 'Get a customer in scope', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Patch(
            uriTemplate: '/admin/customers/{id}',
            security: "is_granted('ROLE_ADMIN')",
            input: AdminUpdateCustomerInput::class,
            inputFormats: ['json' => ['application/merge-patch+json', 'application/json']],
            read: false,
            processor: AdminCustomerProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(summary: 'Update a customer', description: 'Absent or null fields are left unchanged; an address replaces the current addresses; a password replaces the current one.', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Post(
            uriTemplate: '/admin/customers/{id}/deactivate',
            name: 'api_admin_customers_deactivate',
            status: 200,
            security: "is_granted('ROLE_ADMIN')",
            read: false,
            deserialize: false,
            validate: false,
            processor: AdminCustomerProcessor::class,
            openapi: new OpenApiOperation(summary: 'Deactivate a customer account', description: 'Soft delete: the customer can no longer log in. No body.', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Post(
            uriTemplate: '/admin/customers/{id}/reactivate',
            name: 'api_admin_customers_reactivate',
            status: 200,
            security: "is_granted('ROLE_ADMIN')",
            read: false,
            deserialize: false,
            validate: false,
            processor: AdminCustomerProcessor::class,
            openapi: new OpenApiOperation(summary: 'Reactivate a customer account', description: 'No body.', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminCustomerResource
{
    /**
     * @param list<AddressOutput> $addresses
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?string $email = null,
        public readonly ?string $firstname = null,
        public readonly ?string $lastname = null,
        // Calendar date, no time nor time zone (#85): YYYY-MM-DD.
        #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])]
        public readonly ?\DateTimeImmutable $birthDate = null,
        public readonly ?string $phone = null,
        public readonly array $addresses = [],
        public readonly bool $deleted = false,
        public readonly ?\DateTimeImmutable $deletedAt = null,
        public readonly ?\DateTimeImmutable $anonymizedAt = null,
        public readonly ?\DateTimeImmutable $createdAt = null,
        public readonly ?\DateTimeImmutable $updatedAt = null,
    ) {
    }

    public static function fromEntity(Customer $customer): self
    {
        $addresses = [];
        foreach ($customer->getAddresses() as $address) {
            $addresses[] = AddressOutput::fromEntity($address);
        }

        return new self(
            id: $customer->getId(),
            email: $customer->getEmail(),
            firstname: $customer->getFirstname(),
            lastname: $customer->getLastname(),
            birthDate: $customer->getBirthDate(),
            phone: $customer->getPhone(),
            addresses: $addresses,
            deleted: $customer->isDeleted(),
            deletedAt: $customer->getDeletedAt(),
            anonymizedAt: $customer->getAnonymizedAt(),
            createdAt: $customer->getCreatedAt(),
            updatedAt: $customer->getUpdatedAt(),
        );
    }
}
