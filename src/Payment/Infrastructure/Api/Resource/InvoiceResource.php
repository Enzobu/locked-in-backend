<?php

namespace App\Payment\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response as OpenApiResponse;
use App\Payment\Domain\Entity\Invoice;
use App\Payment\Domain\Enum\InvoicePurpose;
use App\Payment\Domain\Enum\InvoiceType;
use App\Payment\Infrastructure\Api\Provider\InvoicePdfProvider;
use App\Payment\Infrastructure\Api\Provider\InvoiceProvider;

/**
 * Invoices and credit notes of the authenticated customer (#91), latest
 * first. The PDF is downloaded from pdfUrl.
 */
#[ApiResource(
    shortName: 'Invoice',
    operations: [
        new GetCollection(
            uriTemplate: '/invoices',
            security: "is_granted('ROLE_CUSTOMER')",
            provider: InvoiceProvider::class,
            openapi: new OpenApiOperation(
                summary: 'List my invoices and credit notes',
                parameters: [
                    new Parameter(name: 'reservationId', in: 'query', description: 'Only the documents of this reservation.', required: false, schema: ['type' => 'integer']),
                ],
            ),
        ),
        new Get(
            uriTemplate: '/invoices/{id}',
            security: "is_granted('ROLE_CUSTOMER')",
            provider: InvoiceProvider::class,
            openapi: new OpenApiOperation(summary: 'Get one of my invoices or credit notes'),
        ),
        new Get(
            uriTemplate: '/invoices/{id}/pdf',
            name: 'api_invoices_pdf',
            security: "is_granted('ROLE_CUSTOMER')",
            provider: InvoicePdfProvider::class,
            // PDF; JSON accepted too, so a client asking for JSON still gets the file (and JSON errors).
            outputFormats: ['pdf' => ['application/pdf'], 'jsonld' => ['application/ld+json'], 'json' => ['application/json']],
            openapi: new OpenApiOperation(
                summary: 'Download one of my invoices or credit notes as a PDF',
                responses: ['200' => new OpenApiResponse(description: 'The PDF document', content: new \ArrayObject(['application/pdf' => ['schema' => ['type' => 'string', 'format' => 'binary']]]))],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class InvoiceResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?InvoiceType $type = null,
        public readonly ?InvoicePurpose $purpose = null,
        // "FA-2026-000001" (invoice), "AV-2026-000001" (credit note).
        public readonly ?string $number = null,
        public readonly ?\DateTimeImmutable $issuedAt = null,
        public readonly ?int $reservationId = null,
        public readonly ?string $reservationCode = null,
        // Credit note: number of the invoice it cancels (in part).
        public readonly ?string $creditedInvoiceNumber = null,
        public readonly ?string $description = null,
        public readonly ?\DateTimeImmutable $serviceStartsAt = null,
        public readonly ?\DateTimeImmutable $serviceEndsAt = null,
        public readonly ?string $currency = null,
        public readonly ?int $amountExcludingTaxCents = null,
        public readonly ?int $vatAmountCents = null,
        public readonly ?int $amountIncludingTaxCents = null,
        // VAT rate in basis points: 2000 = 20 %.
        public readonly ?int $vatRateBasisPoints = null,
        public readonly ?string $pdfUrl = null,
    ) {
    }

    public static function fromEntity(Invoice $invoice, string $pdfUrl): self
    {
        $reservation = $invoice->getReservation();

        return new self(
            id: $invoice->getId(),
            type: $invoice->getType(),
            purpose: $invoice->getPurpose(),
            number: $invoice->getNumber(),
            issuedAt: $invoice->getIssuedAt(),
            reservationId: $reservation->getId(),
            reservationCode: $reservation->getPublicCode(),
            creditedInvoiceNumber: $invoice->getCreditedInvoice()?->getNumber(),
            description: $invoice->getDescription(),
            serviceStartsAt: $invoice->getServiceStartsAt(),
            serviceEndsAt: $invoice->getServiceEndsAt(),
            currency: $invoice->getCurrency(),
            amountExcludingTaxCents: $invoice->getAmountExcludingTaxCents(),
            vatAmountCents: $invoice->getVatAmountCents(),
            amountIncludingTaxCents: $invoice->getAmountIncludingTaxCents(),
            vatRateBasisPoints: $invoice->getVatRateBasisPoints(),
            pdfUrl: $pdfUrl,
        );
    }
}
