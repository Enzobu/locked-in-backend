<?php

namespace App\Payment\Application\Invoicing;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Entity\Invoice;
use App\Payment\Domain\Enum\InvoicePurpose;
use App\Payment\Domain\Enum\InvoiceType;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Payment\Domain\Port\InvoiceMailerInterface;
use App\Payment\Domain\Repository\InvoiceRepositoryInterface;
use App\Payment\Domain\Service\VatBreakdown;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Issues the invoices and credit notes a reservation is due (#91), from its
 * payment state. Idempotent: it compares what is due with what was already
 * issued, and only issues what is missing. Called after each payment or
 * refund event of the webhook, and by app:invoices:sync as a safety net.
 *
 * | Document               | Due when                                                         |
 * |------------------------|------------------------------------------------------------------|
 * | booking invoice        | initial payment succeeded and the reservation was confirmed     |
 * | overtime invoice       | overtime charge succeeded                                       |
 * | credit note            | refund succeeded: the refunded amount not credited yet          |
 *
 * A payment that only arrived after the cancellation or the expiry (refunded
 * at once, the slot was gone) is not a sale: no invoice, no credit note.
 *
 * Must run in a transaction: the reservation is locked, then each document
 * takes the next number of its series under a lock, so the series has no
 * gaps. Each new document is emailed to the customer; a failed email is
 * logged and retried by app:invoices:sync, it never fails the issue.
 */
final class InvoiceIssuer
{
    public function __construct(
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly InvoiceMailerInterface $mailer,
        private readonly InvoicingSettings $settings,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return list<Invoice> the documents issued by this call
     */
    public function issueDue(Reservation $reservation): array
    {
        if ($reservation->getId() === null) {
            return [];
        }

        $this->invoices->lockReservation($reservation);

        $existing = [];
        foreach ($this->invoices->findByReservation($reservation) as $document) {
            $existing[$document->getDocumentKey()] = $document;
        }

        $issued = [];

        $bookingInvoice = $existing[Invoice::invoiceKey(InvoicePurpose::BOOKING, $reservation)] ?? null;
        if ($bookingInvoice === null && self::bookingIsDue($reservation)) {
            $bookingInvoice = $issued[] = $this->issueInvoice($reservation, InvoicePurpose::BOOKING);
        }

        if (!isset($existing[Invoice::invoiceKey(InvoicePurpose::OVERTIME, $reservation)]) && self::overtimeIsDue($reservation)) {
            $issued[] = $this->issueInvoice($reservation, InvoicePurpose::OVERTIME);
        }

        if ($bookingInvoice !== null) {
            $creditNote = $this->issueCreditNoteIfDue($reservation, $bookingInvoice, array_values($existing));
            if ($creditNote !== null) {
                $issued[] = $creditNote;
            }
        }

        foreach ($issued as $document) {
            $this->deliver($document);
        }

        return $issued;
    }

    /**
     * Emails a document to its customer, unless the customer is anonymized.
     * Returns false when the email could not be queued.
     */
    public function deliver(Invoice $document): bool
    {
        if ($document->getCustomer()->isAnonymized()) {
            return false;
        }

        try {
            $this->mailer->send($document);
        } catch (\Throwable $e) {
            $this->logger->error('Email of document {number} failed: {error}', [
                'number' => $document->getNumber(),
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);

            return false;
        }

        $document->markEmailed($this->clock->now());
        $this->invoices->save($document);

        return true;
    }

    /**
     * The reservation was sold: paid, and confirmed at some point. A
     * reservation cancelled after its start is not refunded, so it was sold
     * too; any other cancelled or expired one was never confirmed, or was
     * refunded (its invoice, if any, is credited).
     */
    public static function bookingIsDue(Reservation $reservation): bool
    {
        if (!$reservation->isPaid() || $reservation->getPlannedAmountCents() <= 0) {
            return false;
        }

        return match ($reservation->getStatus()) {
            ReservationStatus::CONFIRMED, ReservationStatus::ACTIVE, ReservationStatus::COMPLETED => true,
            ReservationStatus::CANCELLED => $reservation->getRefundStatus() === RefundStatus::NOT_APPLICABLE,
            default => false,
        };
    }

    public static function overtimeIsDue(Reservation $reservation): bool
    {
        return $reservation->getOvertimeAmountCents() > 0
            && $reservation->getOvertimePaymentStatus() === PaymentStatus::SUCCEEDED
            && $reservation->getActualEndsAt() !== null;
    }

    private function issueInvoice(Reservation $reservation, InvoicePurpose $purpose): Invoice
    {
        $locker = $reservation->getLocker() ?? throw new \LogicException('A reservation always has a locker.');
        $bay = $locker->getLockerBay() ?? throw new \LogicException('A locker always has a bay.');
        $company = $bay->getCompany() ?? throw new \LogicException('A bay always has a company.');
        $customer = $reservation->getCustomer() ?? throw new \LogicException('A reservation always has a customer.');
        $startsAt = $reservation->getStartsAt() ?? throw new \LogicException('A reservation always has a start.');
        $endsAt = $reservation->getEndsAt() ?? throw new \LogicException('A reservation always has an end.');

        $now = $this->clock->now();
        $rate = $this->settings->vatRateBasisPoints();

        if ($purpose === InvoicePurpose::BOOKING) {
            $amounts = VatBreakdown::fromIncludingTax($reservation->getPlannedAmountCents(), $rate);
            $description = sprintf('Location du casier n° %d, %s', (int) $locker->getNumber(), self::place($bay->getName(), $bay->getAddress()?->getStreet(), $bay->getAddress()?->getPostalCode(), $bay->getAddress()?->getCity(), $bay->getAddress()?->getNumber()));
            $paymentId = $reservation->getPaymentIntentId();
            [$serviceStartsAt, $serviceEndsAt] = [$startsAt, $endsAt];
        } else {
            $amounts = VatBreakdown::fromIncludingTax($reservation->getOvertimeAmountCents(), $rate);
            $description = sprintf('Dépassement de %d min de la réservation %s, casier n° %d, %s', $reservation->getOvertimeMinutes(), (string) $reservation->getPublicCode(), (int) $locker->getNumber(), (string) $bay->getName());
            $paymentId = $reservation->getOvertimePaymentIntentId();
            [$serviceStartsAt, $serviceEndsAt] = [$endsAt, $reservation->getActualEndsAt() ?? $endsAt];
        }

        $invoice = Invoice::invoice(
            $purpose,
            $this->number(InvoiceType::INVOICE, $now),
            $now,
            $reservation,
            $company,
            $paymentId,
            $amounts,
            $description,
            $serviceStartsAt,
            $serviceEndsAt,
            $this->settings->seller(),
            self::buyer($customer),
        );
        $this->invoices->save($invoice);

        return $invoice;
    }

    /**
     * Credits the refunded part of the invoice not credited yet. The refunded
     * amount is the total refunded on the payment (the provider reports a
     * running total), capped by the invoice amount.
     *
     * @param list<Invoice> $existing
     */
    private function issueCreditNoteIfDue(Reservation $reservation, Invoice $invoice, array $existing): ?Invoice
    {
        if ($reservation->getRefundStatus() !== RefundStatus::SUCCEEDED || $reservation->getRefundAmountCents() <= 0) {
            return null;
        }

        $creditNotes = array_values(array_filter(
            $existing,
            static fn (Invoice $document): bool => $document->isCreditNote() && $document->getCreditedInvoice()?->getId() === $invoice->getId(),
        ));
        $credited = array_sum(array_map(static fn (Invoice $note): int => $note->getAmountIncludingTaxCents(), $creditNotes));
        $refunded = min($reservation->getRefundAmountCents(), $invoice->getAmountIncludingTaxCents());
        if ($refunded <= $credited) {
            return null;
        }

        $now = $this->clock->now();
        $amount = $refunded - $credited;
        $creditNote = $invoice->creditNote(
            $this->number(InvoiceType::CREDIT_NOTE, $now),
            \count($creditNotes) + 1,
            $now,
            $reservation->getRefundId(),
            VatBreakdown::fromIncludingTax($amount, $invoice->getVatRateBasisPoints()),
            sprintf(
                'Remboursement %s de la facture %s (%s)',
                $amount === $invoice->getAmountIncludingTaxCents() ? 'total' : 'partiel',
                $invoice->getNumber(),
                $invoice->getDescription(),
            ),
            $this->settings->seller(),
        );
        $this->invoices->save($creditNote);

        return $creditNote;
    }

    /**
     * "FA-2026-000042": series of the document type and of the issue year
     * (in the display time zone), then the next number of that series.
     */
    private function number(InvoiceType $type, \DateTimeImmutable $issuedAt): string
    {
        $series = sprintf('%s-%s', $type->seriesPrefix(), $issuedAt->setTimezone($this->settings->timezone())->format('Y'));

        return sprintf('%s-%06d', $series, $this->invoices->nextNumber($series));
    }

    /**
     * @return array<string, string>
     */
    private static function buyer(Customer $customer): array
    {
        $buyer = [
            'name' => trim(sprintf('%s %s', $customer->getFirstname() ?? '', $customer->getLastname() ?? '')),
            'email' => (string) $customer->getEmail(),
        ];

        $address = $customer->getPrimaryAddress();
        if ($address !== null) {
            $street = trim(sprintf('%s %s', $address->getNumber() ?? '', $address->getStreet() ?? ''));
            $complement = $address->getComplement();
            $buyer['address'] = implode(', ', array_filter([
                $street,
                $complement !== null && $complement !== '' ? $complement : null,
                $address->getCity(),
                $address->getCountry(),
            ], static fn (?string $part): bool => $part !== null && $part !== ''));
        }

        return $buyer;
    }

    private static function place(?string $name, ?string $street, ?string $postalCode, ?string $city, ?string $number): string
    {
        $line = trim(sprintf('%s %s', $number ?? '', $street ?? ''));
        $town = trim(sprintf('%s %s', $postalCode ?? '', $city ?? ''));
        $address = implode(', ', array_filter([$line, $town], static fn (string $part): bool => $part !== ''));

        return $address !== '' ? sprintf('%s (%s)', (string) $name, $address) : (string) $name;
    }

}
