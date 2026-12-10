<?php

namespace App\Payment\Domain\Entity;

use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Company;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Enum\InvoicePurpose;
use App\Payment\Domain\Enum\InvoiceType;
use App\Payment\Domain\Service\VatBreakdown;
use Doctrine\ORM\Mapping as ORM;

/**
 * An invoice or a credit note issued to a customer (#91).
 *
 * Immutable once issued: every legal mention (seller, buyer, description,
 * amounts, VAT rate) is copied at issue time, so a later change of the
 * company, the customer or the price never alters a document already sent.
 * Only the email delivery date changes afterwards. The PDF is rendered from
 * these fields, always the same way.
 *
 * The platform is the seller (decision of #91/#98, see docs/invoicing.md):
 * the company operating the locker is recorded for the revenue report and
 * the payouts, it does not appear as the seller.
 */
#[ORM\Entity]
#[ORM\Table(name: 'invoice')]
#[ORM\UniqueConstraint(name: 'uniq_invoice_number', columns: ['number'])]
// One invoice per reservation and purpose, one credit note per refund step.
#[ORM\UniqueConstraint(name: 'uniq_invoice_document_key', columns: ['document_key'])]
#[ORM\Index(name: 'idx_invoice_customer_issued_at', columns: ['customer_id', 'issued_at'])]
#[ORM\Index(name: 'idx_invoice_company_issued_at', columns: ['company_id', 'issued_at'])]
#[ORM\Index(name: 'idx_invoice_emailed_at', columns: ['emailed_at'])]
class Invoice
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, enumType: InvoiceType::class)]
    private InvoiceType $type;

    #[ORM\Column(length: 20, enumType: InvoicePurpose::class)]
    private InvoicePurpose $purpose;

    // "FA-2026-000001", "AV-2026-000001": continuous, without gaps, per series.
    #[ORM\Column(length: 32)]
    private string $number;

    #[ORM\Column(length: 100)]
    private string $documentKey;

    #[ORM\Column]
    private \DateTimeImmutable $issuedAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Reservation $reservation;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Customer $customer;

    // Company operating the locker: revenue report and payouts (#98).
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Company $company;

    // Invoice cancelled (in part) by a credit note.
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?Invoice $creditedInvoice = null;

    // Provider payment (invoice) or refund (credit note).
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $paymentId = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $refundId = null;

    #[ORM\Column(length: 3)]
    private string $currency;

    #[ORM\Column]
    private int $amountExcludingTaxCents;

    #[ORM\Column]
    private int $vatAmountCents;

    #[ORM\Column]
    private int $amountIncludingTaxCents;

    #[ORM\Column]
    private int $vatRateBasisPoints;

    // Line of the document: what was sold, and the period of the service.
    #[ORM\Column(length: 255)]
    private string $description;

    #[ORM\Column]
    private \DateTimeImmutable $serviceStartsAt;

    #[ORM\Column]
    private \DateTimeImmutable $serviceEndsAt;

    /** @var array<string, string> */
    #[ORM\Column(type: 'json')]
    private array $seller;

    /** @var array<string, string> */
    #[ORM\Column(type: 'json')]
    private array $buyer;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $emailedAt = null;

    /**
     * @param array<string, string> $seller
     * @param array<string, string> $buyer
     */
    private function __construct(
        InvoiceType $type,
        InvoicePurpose $purpose,
        string $number,
        string $documentKey,
        \DateTimeImmutable $issuedAt,
        Reservation $reservation,
        Customer $customer,
        Company $company,
        string $currency,
        VatBreakdown $amounts,
        string $description,
        \DateTimeImmutable $serviceStartsAt,
        \DateTimeImmutable $serviceEndsAt,
        array $seller,
        array $buyer,
    ) {
        $this->type = $type;
        $this->purpose = $purpose;
        $this->number = $number;
        $this->documentKey = $documentKey;
        $this->issuedAt = $issuedAt;
        $this->reservation = $reservation;
        $this->customer = $customer;
        $this->company = $company;
        $this->currency = $currency;
        $this->amountExcludingTaxCents = $amounts->excludingTaxCents;
        $this->vatAmountCents = $amounts->vatCents;
        $this->amountIncludingTaxCents = $amounts->includingTaxCents;
        $this->vatRateBasisPoints = $amounts->rateBasisPoints;
        $this->description = $description;
        $this->serviceStartsAt = $serviceStartsAt;
        $this->serviceEndsAt = $serviceEndsAt;
        $this->seller = $seller;
        $this->buyer = $buyer;
    }

    /**
     * @param array<string, string> $seller
     * @param array<string, string> $buyer
     */
    public static function invoice(
        InvoicePurpose $purpose,
        string $number,
        \DateTimeImmutable $issuedAt,
        Reservation $reservation,
        Company $company,
        ?string $paymentId,
        VatBreakdown $amounts,
        string $description,
        \DateTimeImmutable $serviceStartsAt,
        \DateTimeImmutable $serviceEndsAt,
        array $seller,
        array $buyer,
    ): self {
        $invoice = new self(
            InvoiceType::INVOICE,
            $purpose,
            $number,
            self::invoiceKey($purpose, $reservation),
            $issuedAt,
            $reservation,
            $reservation->getCustomer() ?? throw new \LogicException('A reservation always has a customer.'),
            $company,
            $reservation->getCurrency(),
            $amounts,
            $description,
            $serviceStartsAt,
            $serviceEndsAt,
            $seller,
            $buyer,
        );
        $invoice->paymentId = $paymentId;

        return $invoice;
    }

    /**
     * Credit note of $amounts on this invoice, the $sequence-th one.
     *
     * @param array<string, string> $seller
     */
    public function creditNote(
        string $number,
        int $sequence,
        \DateTimeImmutable $issuedAt,
        ?string $refundId,
        VatBreakdown $amounts,
        string $description,
        array $seller,
    ): self {
        if ($this->type !== InvoiceType::INVOICE) {
            throw new \LogicException('Only an invoice can be credited.');
        }

        $creditNote = new self(
            InvoiceType::CREDIT_NOTE,
            $this->purpose,
            $number,
            sprintf('credit-%s-%d', $this->documentKey, $sequence),
            $issuedAt,
            $this->reservation,
            $this->customer,
            $this->company,
            $this->currency,
            $amounts,
            $description,
            $this->serviceStartsAt,
            $this->serviceEndsAt,
            $seller,
            // The buyer of the credited invoice, even if the customer changed since.
            $this->buyer,
        );
        $creditNote->creditedInvoice = $this;
        $creditNote->paymentId = $this->paymentId;
        $creditNote->refundId = $refundId;

        return $creditNote;
    }

    /**
     * Unique key of the invoice of a reservation for a purpose.
     */
    public static function invoiceKey(InvoicePurpose $purpose, Reservation $reservation): string
    {
        return sprintf('%s-%d', $purpose->value, (int) $reservation->getId());
    }

    public function markEmailed(\DateTimeImmutable $at): void
    {
        $this->emailedAt = $at;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): InvoiceType
    {
        return $this->type;
    }

    public function isCreditNote(): bool
    {
        return $this->type === InvoiceType::CREDIT_NOTE;
    }

    public function getPurpose(): InvoicePurpose
    {
        return $this->purpose;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getDocumentKey(): string
    {
        return $this->documentKey;
    }

    public function getIssuedAt(): \DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function getReservation(): Reservation
    {
        return $this->reservation;
    }

    public function getCustomer(): Customer
    {
        return $this->customer;
    }

    public function getCompany(): Company
    {
        return $this->company;
    }

    public function getCreditedInvoice(): ?Invoice
    {
        return $this->creditedInvoice;
    }

    public function getPaymentId(): ?string
    {
        return $this->paymentId;
    }

    public function getRefundId(): ?string
    {
        return $this->refundId;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getAmountExcludingTaxCents(): int
    {
        return $this->amountExcludingTaxCents;
    }

    public function getVatAmountCents(): int
    {
        return $this->vatAmountCents;
    }

    public function getAmountIncludingTaxCents(): int
    {
        return $this->amountIncludingTaxCents;
    }

    public function getVatRateBasisPoints(): int
    {
        return $this->vatRateBasisPoints;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getServiceStartsAt(): \DateTimeImmutable
    {
        return $this->serviceStartsAt;
    }

    public function getServiceEndsAt(): \DateTimeImmutable
    {
        return $this->serviceEndsAt;
    }

    /**
     * @return array<string, string>
     */
    public function getSeller(): array
    {
        return $this->seller;
    }

    /**
     * @return array<string, string>
     */
    public function getBuyer(): array
    {
        return $this->buyer;
    }

    public function getEmailedAt(): ?\DateTimeImmutable
    {
        return $this->emailedAt;
    }
}
