<?php

namespace App\Payment\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Payment\Domain\Entity\Payout;
use App\Payment\Domain\Enum\PayoutStatus;
use App\Payment\Infrastructure\Api\Dto\Admin\AdminCompanyReference;
use App\Payment\Infrastructure\Api\Provider\Admin\AdminPayoutProvider;

/**
 * Monthly payout of a company's share of the sales (#98), in scope.
 */
#[ApiResource(
    shortName: 'AdminPayout',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/payouts',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminPayoutProvider::class,
            openapi: new OpenApiOperation(
                summary: 'List the payouts in scope, latest month first',
                parameters: [
                    new Parameter(name: 'companyId', in: 'query', description: 'Only the payouts of this company.', required: false, schema: ['type' => 'integer']),
                ],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Get(
            uriTemplate: '/admin/payouts/{id}',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminPayoutProvider::class,
            openapi: new OpenApiOperation(summary: 'Get a payout in scope', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminPayoutResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?AdminCompanyReference $company = null,
        // Month of the sales: "2026-12".
        public readonly ?string $period = null,
        public readonly ?string $currency = null,
        // Invoices and credit notes of the month, including tax.
        public readonly ?int $salesCents = null,
        public readonly ?int $refundsCents = null,
        public readonly ?int $commissionRateBasisPoints = null,
        public readonly ?int $commissionCents = null,
        // Amount carried over from the previous payout (negative after refunds).
        public readonly ?int $carriedOverCents = null,
        // sales - refunds - commission + carried over.
        public readonly ?int $amountCents = null,
        public readonly ?PayoutStatus $status = null,
        public readonly ?string $transferId = null,
        public readonly ?string $failureReason = null,
        public readonly ?\DateTimeImmutable $createdAt = null,
        public readonly ?\DateTimeImmutable $paidAt = null,
    ) {
    }

    public static function fromEntity(Payout $payout): self
    {
        return new self(
            id: $payout->getId(),
            company: AdminCompanyReference::fromEntity($payout->getCompany()),
            period: $payout->getPeriodStart()->format('Y-m'),
            currency: $payout->getCurrency(),
            salesCents: $payout->getSalesCents(),
            refundsCents: $payout->getRefundsCents(),
            commissionRateBasisPoints: $payout->getCommissionRateBasisPoints(),
            commissionCents: $payout->getCommissionCents(),
            carriedOverCents: $payout->getCarriedOverCents(),
            amountCents: $payout->getAmountCents(),
            status: $payout->getStatus(),
            transferId: $payout->getTransferId(),
            failureReason: $payout->getFailureReason(),
            createdAt: $payout->getCreatedAt(),
            paidAt: $payout->getPaidAt(),
        );
    }
}
