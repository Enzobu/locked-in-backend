<?php

namespace App\Identity\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\RequestBody;
use ApiPlatform\OpenApi\Model\Response as OpenApiResponse;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Infrastructure\Api\Dto\AcceptedRequestOutput;
use App\Identity\Infrastructure\Api\Dto\AccountEmailInput;
use App\Identity\Infrastructure\Api\Dto\AddressOutput;
use App\Identity\Infrastructure\Api\Dto\AuthTokenOutput;
use App\Identity\Infrastructure\Api\Dto\CustomerDataExportOutput;
use App\Identity\Infrastructure\Api\Dto\DeleteCustomerAccountInput;
use App\Identity\Infrastructure\Api\Dto\RegisterCustomerInput;
use App\Identity\Infrastructure\Api\Dto\UpdateCustomerProfileInput;
use App\Identity\Infrastructure\Api\Dto\VerifyEmailInput;
use App\Identity\Infrastructure\Api\Processor\ConfirmCustomerEmailChangeProcessor;
use App\Identity\Infrastructure\Api\Processor\DeleteCustomerAccountProcessor;
use App\Identity\Infrastructure\Api\Processor\RegisterCustomerProcessor;
use App\Identity\Infrastructure\Api\Processor\ResendEmailVerificationProcessor;
use App\Identity\Infrastructure\Api\Processor\UpdateCustomerProfileProcessor;
use App\Identity\Infrastructure\Api\Processor\VerifyCustomerEmailProcessor;
use App\Identity\Infrastructure\Api\Provider\CurrentCustomerProvider;
use App\Identity\Infrastructure\Api\Provider\CustomerDataExportProvider;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;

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
        new Get(
            uriTemplate: '/customers/me/export',
            name: 'api_customer_export',
            security: "is_granted('ROLE_CUSTOMER')",
            output: CustomerDataExportOutput::class,
            provider: CustomerDataExportProvider::class,
            openapi: new OpenApiOperation(
                summary: 'Export the personal data of the current customer',
                description: 'Right to data portability (GDPR): profile, addresses, reservations with their payments, and locker actions of the authenticated customer, as JSON. Never contains the password hash nor data of other customers.',
            ),
        ),
        new Delete(
            uriTemplate: '/customers/me',
            name: 'api_customer_delete',
            security: "is_granted('ROLE_CUSTOMER')",
            input: DeleteCustomerAccountInput::class,
            output: false,
            inputFormats: ['json' => ['application/json']],
            read: false,
            // DELETE requests are neither deserialized nor validated by default.
            deserialize: true,
            validate: true,
            processor: DeleteCustomerAccountProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Delete the current customer account',
                description: 'Confirmed by the current password. Erases the personal data immediately and logs the customer out (the token stops working). Past reservations and payments are kept without personal data. 403 when the password is wrong (429 after 5 wrong passwords in 15 minutes), 409 while a reservation is open (pending payment, confirmed or in use) or a payment is being processed, 503 when the payment provider cannot be reached.',
                // API Platform does not document a body on DELETE by itself.
                requestBody: new RequestBody(
                    description: 'Current password of the account',
                    content: new \ArrayObject(['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['password'],
                        'properties' => ['password' => ['type' => 'string']],
                    ]]]),
                    required: true,
                ),
                responses: [
                    '204' => new OpenApiResponse(description: 'Account deleted'),
                    '403' => new OpenApiResponse(description: 'Wrong password'),
                    '409' => new OpenApiResponse(description: 'A reservation is open or a payment is being processed'),
                    '422' => new OpenApiResponse(description: 'Missing password'),
                    '429' => new OpenApiResponse(description: 'Too many wrong passwords, retry later'),
                    '503' => new OpenApiResponse(description: 'Payment provider unavailable, nothing was deleted'),
                ],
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
                description: 'Updates the customer linked to the JWT token without requiring a customer id in the URL. Absent or null fields are left unchanged; an embedded address replaces the current one. locale (fr, en, de, it) is the language of the emails. phone uses the international format (+33612345678; spaces, dots and dashes tolerated), an empty string removes it. A new email is not applied right away: it needs currentPassword, is returned as pendingEmail and receives a confirmation link (POST /api/customers/me/email/confirm); the current email keeps working until then. Sending the current email again cancels the pending change, sending the pending one sends a new link. 403 when currentPassword is wrong (429 after 5 wrong passwords in 15 minutes), 409 when the new email belongs to another account, 422 on invalid fields or a missing currentPassword.',
                responses: [
                    '200' => new OpenApiResponse(description: 'Profile updated'),
                    '403' => new OpenApiResponse(description: 'Wrong current password (email change)'),
                    '409' => new OpenApiResponse(description: 'The new email belongs to another account'),
                    '422' => new OpenApiResponse(description: 'Invalid field, or email change without currentPassword'),
                    '429' => new OpenApiResponse(description: 'Too many wrong passwords, retry later'),
                ],
            ),
        ),
        new Post(
            uriTemplate: '/customers/me/email/confirm',
            name: 'api_customer_confirm_email_change',
            status: 200,
            security: "is_granted('ROLE_CUSTOMER')",
            input: VerifyEmailInput::class,
            output: AuthTokenOutput::class,
            processor: ConfirmCustomerEmailChangeProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Confirm a new email address',
                description: 'Token of the link sent to the pending email (valid 24 hours, single use), by the customer who asked for the change. The email is replaced, the previous address is notified, and every session of the account is revoked (the JWT carries the email): the response carries a new JWT and refresh token for the caller. 400 when the link is invalid, expired, already used, of another account or replaced by a newer request; 409 when another account took the address in the meantime (the pending change is cancelled).',
                responses: [
                    '200' => new OpenApiResponse(description: 'Email changed, new tokens'),
                    '400' => new OpenApiResponse(description: 'Invalid, expired or used link'),
                    '409' => new OpenApiResponse(description: 'The address now belongs to another account'),
                ],
            ),
        ),
        new Post(
            uriTemplate: '/register',
            name: 'api_customer_register',
            status: 202,
            input: RegisterCustomerInput::class,
            output: AcceptedRequestOutput::class,
            processor: RegisterCustomerProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Register a customer',
                description: 'Public registration. Always 202 with the same body, whether the address already has an account or not: the outcome is only told by email (confirmation link for a new account, password reset link for an existing one). The account cannot log in until its address is confirmed (POST /api/register/verify). acceptedLegalVersions is required: the version of each legal document in force (GET /api/legal/documents), 422 when one is missing or outdated. birthDate is optional; locale (fr, en, de, it) sets the language of the emails and defaults to Accept-Language, then fr. 429 after 5 requests in 15 minutes from the same IP.',
            ),
        ),
        new Post(
            uriTemplate: '/register/verify',
            name: 'api_customer_verify_email',
            status: 200,
            input: VerifyEmailInput::class,
            output: AuthTokenOutput::class,
            processor: VerifyCustomerEmailProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Confirm the email address of a new account',
                description: 'Token of the link sent at registration (valid 48 hours, single use). Returns a JWT: the customer is logged in. 400 when the link is invalid, expired or already used.',
            ),
        ),
        new Post(
            uriTemplate: '/register/resend-verification',
            name: 'api_customer_resend_verification',
            status: 202,
            input: AccountEmailInput::class,
            output: AcceptedRequestOutput::class,
            processor: ResendEmailVerificationProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Send a new confirmation link',
                description: 'Always 202 with the same body. A new link is sent only when the address has an account that is not confirmed yet; the previous links stop working.',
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
        // New email waiting for the confirmation link, null when none.
        public readonly ?string $pendingEmail = null,
        public readonly ?string $firstname = null,
        public readonly ?string $lastname = null,
        // Calendar date, no time nor time zone (#85): YYYY-MM-DD.
        #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])]
        public readonly ?\DateTimeImmutable $birthDate = null,
        public readonly ?string $phone = null,
        public readonly ?string $locale = null,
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
            pendingEmail: $customer->getPendingEmail(),
            firstname: $customer->getFirstname(),
            lastname: $customer->getLastname(),
            birthDate: $customer->getBirthDate(),
            phone: $customer->getPhone(),
            locale: $customer->getLocale(),
            roles: array_values($customer->getRoles()),
            createdAt: $customer->getCreatedAt(),
            updatedAt: $customer->getUpdatedAt(),
            addresses: $addresses,
        );
    }
}
