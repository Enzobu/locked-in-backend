<?php

namespace App\Identity\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Infrastructure\Api\Dto\AddressOutput;
use App\Identity\Infrastructure\Api\Dto\RegisteredCustomerOutput;
use App\Identity\Infrastructure\Api\Dto\RegisterCustomerInput;
use App\Identity\Infrastructure\Api\Dto\UpdateCustomerProfileInput;
use App\Identity\Infrastructure\Api\Processor\RegisterCustomerProcessor;
use App\Identity\Infrastructure\Api\Processor\UpdateCustomerProfileProcessor;
use App\Identity\Infrastructure\Api\Provider\CurrentCustomerProvider;

/**
 * Customer account as exposed by the API: the authenticated customer's profile.
 * The Customer entity is never serialized directly.
 */
#[ApiResource(
    shortName: 'Customer',
    operations: [
        new Get(
            uriTemplate: '/customers/me',
            name: 'api_customer_me',
            provider: CurrentCustomerProvider::class,
            openapi: new OpenApiOperation(
                summary: 'Get current authenticated customer profile',
                description: 'Returns the profile of the customer associated with the JWT token.',
            ),
        ),
        new Patch(
            uriTemplate: '/customers',
            security: "is_granted('ROLE_CUSTOMER')",
            input: UpdateCustomerProfileInput::class,
            // PATCH defaults to application/merge-patch+json only; plain JSON
            // was accepted before the DTO migration and stays accepted.
            inputFormats: ['json' => ['application/merge-patch+json', 'application/json']],
            read: false,
            processor: UpdateCustomerProfileProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Update current authenticated customer profile',
                description: 'Updates the customer linked to the JWT token without requiring a customer id in the URL. Absent or null fields are left unchanged; an embedded address replaces the current one.',
            ),
        ),
        new Post(
            uriTemplate: '/register',
            name: 'api_customer_register',
            input: RegisterCustomerInput::class,
            output: RegisteredCustomerOutput::class,
            processor: RegisterCustomerProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Register a customer',
                description: 'Public registration endpoint for customer application users.',
            ),
        ),
    ],
    // Plain JSON first: a request without Accept header gets application/json,
    // as with the former hand-written controllers. JSON-LD stays available.
    outputFormats: ['json' => ['application/json'], 'jsonld' => ['application/ld+json']],
    // Keep explicit nulls (e.g. an address without complement), as the
    // hand-written controllers did.
    normalizationContext: ['skip_null_values' => false],
)]
final class CustomerResource
{
    /**
     * @param list<string>        $roles
     * @param list<AddressOutput> $addresses
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?string $email = null,
        public readonly ?string $firstname = null,
        public readonly ?string $lastname = null,
        public readonly ?\DateTimeImmutable $birthDate = null,
        public readonly array $roles = [],
        public readonly ?\DateTimeImmutable $createdAt = null,
        public readonly ?\DateTimeImmutable $updatedAt = null,
        public readonly array $addresses = [],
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
            roles: array_values($customer->getRoles()),
            createdAt: $customer->getCreatedAt(),
            updatedAt: $customer->getUpdatedAt(),
            addresses: $addresses,
        );
    }
}
