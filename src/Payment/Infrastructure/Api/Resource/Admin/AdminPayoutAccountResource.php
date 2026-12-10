<?php

namespace App\Payment\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Payment\Domain\Entity\PayoutAccount;
use App\Payment\Domain\Enum\PayoutAccountStatus;
use App\Payment\Infrastructure\Api\Dto\Admin\AdminCompanyReference;
use App\Payment\Infrastructure\Api\Dto\Admin\ChangeCommissionInput;
use App\Payment\Infrastructure\Api\Dto\Admin\OnboardingLinkOutput;
use App\Payment\Infrastructure\Api\Processor\Admin\PayoutAccountProcessor;
use App\Payment\Infrastructure\Api\Provider\Admin\AdminPayoutAccountProvider;

/**
 * How a company is paid its share of the sales (#98): its Stripe Connect
 * account and the platform's commission. Identified by the company id.
 */
#[ApiResource(
    shortName: 'AdminPayoutAccount',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/payout-accounts',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminPayoutAccountProvider::class,
            paginationEnabled: false,
            openapi: new OpenApiOperation(summary: 'Payout account of each company in scope', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Get(
            uriTemplate: '/admin/payout-accounts/{companyId}',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminPayoutAccountProvider::class,
            openapi: new OpenApiOperation(summary: 'Payout account of a company in scope', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Post(
            uriTemplate: '/admin/payout-accounts/{companyId}/onboarding-link',
            name: 'api_admin_payout_accounts_onboarding',
            status: 200,
            security: "is_granted('ROLE_OPERATOR')",
            input: false,
            output: OnboardingLinkOutput::class,
            read: false,
            deserialize: false,
            processor: PayoutAccountProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Start or resume the payout onboarding of a company',
                description: 'Creates the Stripe Connect account of the company on the first call, then returns a new single-use link to the Stripe onboarding (identity, bank account). Stripe brings the user back to BACKOFFICE_APP_URL/companies/{companyId}/payouts?onboarding=return (or =refresh when the link expired). 503 when Stripe is unavailable. No request body.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Post(
            uriTemplate: '/admin/payout-accounts/{companyId}/refresh',
            name: 'api_admin_payout_accounts_refresh',
            status: 200,
            security: "is_granted('ROLE_OPERATOR')",
            input: false,
            read: false,
            deserialize: false,
            processor: PayoutAccountProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Read the status of the payout account from Stripe',
                description: 'To call when the user comes back from the onboarding. 503 when Stripe is unavailable. No request body.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Put(
            uriTemplate: '/admin/payout-accounts/{companyId}/commission',
            name: 'api_admin_payout_accounts_commission',
            status: 200,
            security: "is_granted('ROLE_ADMIN')",
            input: ChangeCommissionInput::class,
            read: false,
            processor: PayoutAccountProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(
                summary: "Set the platform's commission on the company's sales",
                description: 'In basis points of the net sales including tax (1500 = 15 %). Applies to the payouts created afterwards.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminPayoutAccountResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $companyId = null,
        public readonly ?AdminCompanyReference $company = null,
        public readonly ?PayoutAccountStatus $status = null,
        // Stripe connected account ("acct_…"), null before the onboarding.
        public readonly ?string $providerAccountId = null,
        // Platform's commission, in basis points (1500 = 15 %).
        public readonly ?int $commissionRateBasisPoints = null,
        public readonly ?\DateTimeImmutable $updatedAt = null,
    ) {
    }

    public static function fromEntity(PayoutAccount $account): self
    {
        $company = $account->getCompany();

        return new self(
            companyId: $company->getId(),
            company: AdminCompanyReference::fromEntity($company),
            status: $account->getStatus(),
            providerAccountId: $account->getProviderAccountId(),
            commissionRateBasisPoints: $account->getCommissionRateBasisPoints(),
            updatedAt: $account->getId() !== null ? $account->getUpdatedAt() : null,
        );
    }
}
