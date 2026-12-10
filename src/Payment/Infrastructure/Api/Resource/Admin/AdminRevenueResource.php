<?php

namespace App\Payment\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Payment\Domain\Service\CompanyRevenue;
use App\Payment\Infrastructure\Api\Dto\Admin\AdminCompanyReference;
use App\Payment\Infrastructure\Api\Provider\Admin\AdminRevenueProvider;

/**
 * Revenue of each company in scope over a period (#98), from the invoices
 * and credit notes issued in it: sales, refunds, net, VAT, the platform's
 * commission and the company's share.
 */
#[ApiResource(
    shortName: 'AdminRevenue',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/revenue',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminRevenueProvider::class,
            paginationEnabled: false,
            openapi: new OpenApiOperation(
                summary: 'Revenue of each company in scope over a period',
                description: 'One row per company with at least one invoice or credit note issued in the period. Amounts in cents. The period is in the display time zone (APP_TIMEZONE); default: the current month. An invalid date is a 400.',
                parameters: [
                    new Parameter(name: 'from', in: 'query', description: 'First day, YYYY-MM-DD (default: first day of the current month).', required: false, schema: ['type' => 'string', 'format' => 'date']),
                    new Parameter(name: 'to', in: 'query', description: 'Last day included, YYYY-MM-DD (default: last day of the month of from).', required: false, schema: ['type' => 'string', 'format' => 'date']),
                    new Parameter(name: 'companyId', in: 'query', description: 'Only this company.', required: false, schema: ['type' => 'integer']),
                ],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminRevenueResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $companyId = null,
        public readonly ?AdminCompanyReference $company = null,
        public readonly ?string $from = null,
        public readonly ?string $to = null,
        public readonly ?string $currency = null,
        public readonly ?int $invoiceCount = null,
        public readonly ?int $creditNoteCount = null,
        public readonly ?int $salesExcludingTaxCents = null,
        public readonly ?int $salesVatCents = null,
        public readonly ?int $salesIncludingTaxCents = null,
        public readonly ?int $refundsExcludingTaxCents = null,
        public readonly ?int $refundsVatCents = null,
        public readonly ?int $refundsIncludingTaxCents = null,
        public readonly ?int $netExcludingTaxCents = null,
        public readonly ?int $netVatCents = null,
        public readonly ?int $netIncludingTaxCents = null,
        // Current commission of the company (basis points), and its amount on the net sales.
        public readonly ?int $commissionRateBasisPoints = null,
        public readonly ?int $commissionCents = null,
        public readonly ?int $companyShareCents = null,
    ) {
    }

    public static function fromRevenue(CompanyRevenue $revenue, AdminCompanyReference $company, int $commissionRate, string $from, string $to): self
    {
        return new self(
            companyId: $revenue->companyId,
            company: $company,
            from: $from,
            to: $to,
            currency: $revenue->currency,
            invoiceCount: $revenue->invoiceCount,
            creditNoteCount: $revenue->creditNoteCount,
            salesExcludingTaxCents: $revenue->salesExcludingTaxCents,
            salesVatCents: $revenue->salesVatCents,
            salesIncludingTaxCents: $revenue->salesIncludingTaxCents,
            refundsExcludingTaxCents: $revenue->refundsExcludingTaxCents,
            refundsVatCents: $revenue->refundsVatCents,
            refundsIncludingTaxCents: $revenue->refundsIncludingTaxCents,
            netExcludingTaxCents: $revenue->netExcludingTaxCents(),
            netVatCents: $revenue->netVatCents(),
            netIncludingTaxCents: $revenue->netIncludingTaxCents(),
            commissionRateBasisPoints: $commissionRate,
            commissionCents: $revenue->commissionCents($commissionRate),
            companyShareCents: $revenue->companyShareCents($commissionRate),
        );
    }
}
