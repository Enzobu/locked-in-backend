<?php

namespace App\Payment\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response as OpenApiResponse;
use App\Payment\Domain\Entity\Invoice;
use App\Payment\Domain\Enum\InvoicePurpose;
use App\Payment\Domain\Enum\InvoiceType;
use App\Payment\Infrastructure\Api\Dto\Admin\AdminCompanyReference;
use App\Payment\Infrastructure\Api\Dto\Admin\AdminInvoiceCustomer;
use App\Payment\Infrastructure\Api\Processor\Admin\ResendInvoiceProcessor;
use App\Payment\Infrastructure\Api\Provider\Admin\AdminInvoicePdfProvider;
use App\Payment\Infrastructure\Api\Provider\Admin\AdminInvoiceProvider;

/**
 * Invoices and credit notes as read by the back office (#91), inside the
 * user's scope: an operator sees the documents of its company's lockers.
 */
#[ApiResource(
    shortName: 'AdminInvoice',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/invoices',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminInvoiceProvider::class,
            openapi: new OpenApiOperation(
                summary: 'List the invoices and credit notes in scope, latest first',
                parameters: [
                    new Parameter(name: 'companyId', in: 'query', description: 'Only the documents of this company.', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'reservationId', in: 'query', description: 'Only the documents of this reservation.', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'type', in: 'query', description: 'Only invoices or only credit notes.', required: false, schema: ['type' => 'string', 'enum' => ['invoice', 'credit_note']]),
                ],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Get(
            uriTemplate: '/admin/invoices/{id}',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminInvoiceProvider::class,
            openapi: new OpenApiOperation(summary: 'Get an invoice or credit note in scope', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Get(
            uriTemplate: '/admin/invoices/{id}/pdf',
            name: 'api_admin_invoices_pdf',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminInvoicePdfProvider::class,
            // PDF; JSON accepted too, so a client asking for JSON still gets the file (and JSON errors).
            outputFormats: ['pdf' => ['application/pdf'], 'jsonld' => ['application/ld+json'], 'json' => ['application/json']],
            openapi: new OpenApiOperation(
                summary: 'Download an invoice or credit note in scope as a PDF',
                responses: ['200' => new OpenApiResponse(description: 'The PDF document', content: new \ArrayObject(['application/pdf' => ['schema' => ['type' => 'string', 'format' => 'binary']]]))],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Post(
            uriTemplate: '/admin/invoices/{id}/send',
            name: 'api_admin_invoices_send',
            status: 200,
            security: "is_granted('ROLE_OPERATOR')",
            // No body.
            input: false,
            read: false,
            deserialize: false,
            processor: ResendInvoiceProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Email a document to its customer again',
                description: 'Sends the document again, PDF attached, to the current email address of the customer. 409 when the customer is anonymized. No request body.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminInvoiceResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?InvoiceType $type = null,
        public readonly ?InvoicePurpose $purpose = null,
        public readonly ?string $number = null,
        public readonly ?\DateTimeImmutable $issuedAt = null,
        public readonly ?int $reservationId = null,
        public readonly ?string $reservationCode = null,
        public readonly ?string $creditedInvoiceNumber = null,
        public readonly ?AdminInvoiceCustomer $customer = null,
        public readonly ?AdminCompanyReference $company = null,
        public readonly ?string $description = null,
        public readonly ?\DateTimeImmutable $serviceStartsAt = null,
        public readonly ?\DateTimeImmutable $serviceEndsAt = null,
        public readonly ?string $currency = null,
        public readonly ?int $amountExcludingTaxCents = null,
        public readonly ?int $vatAmountCents = null,
        public readonly ?int $amountIncludingTaxCents = null,
        public readonly ?int $vatRateBasisPoints = null,
        // Provider references, to reconcile with the Stripe dashboard.
        public readonly ?string $paymentId = null,
        public readonly ?string $refundId = null,
        // Last time the document was emailed; null: never (customer anonymized, or failure retried hourly).
        public readonly ?\DateTimeImmutable $emailedAt = null,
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
            customer: AdminInvoiceCustomer::fromEntity($invoice->getCustomer()),
            company: AdminCompanyReference::fromEntity($invoice->getCompany()),
            description: $invoice->getDescription(),
            serviceStartsAt: $invoice->getServiceStartsAt(),
            serviceEndsAt: $invoice->getServiceEndsAt(),
            currency: $invoice->getCurrency(),
            amountExcludingTaxCents: $invoice->getAmountExcludingTaxCents(),
            vatAmountCents: $invoice->getVatAmountCents(),
            amountIncludingTaxCents: $invoice->getAmountIncludingTaxCents(),
            vatRateBasisPoints: $invoice->getVatRateBasisPoints(),
            paymentId: $invoice->getPaymentId(),
            refundId: $invoice->getRefundId(),
            emailedAt: $invoice->getEmailedAt(),
            pdfUrl: $pdfUrl,
        );
    }
}
