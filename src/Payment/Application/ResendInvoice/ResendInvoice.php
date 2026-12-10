<?php

namespace App\Payment\Application\ResendInvoice;

use App\Payment\Domain\Entity\Invoice;
use App\Payment\Domain\Exception\InvoiceRecipientUnavailable;
use App\Payment\Domain\Port\InvoiceMailerInterface;
use App\Payment\Domain\Repository\InvoiceRepositoryInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Emails a document to its customer again, at the support's request (#91).
 * Unlike the automatic sending, an error is not swallowed: the caller sees it.
 */
final class ResendInvoice
{
    public function __construct(
        private readonly InvoiceMailerInterface $mailer,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @throws InvoiceRecipientUnavailable
     */
    public function __invoke(Invoice $invoice): Invoice
    {
        if ($invoice->getCustomer()->isAnonymized()) {
            throw InvoiceRecipientUnavailable::anonymized($invoice->getNumber());
        }

        $this->mailer->send($invoice);
        $invoice->markEmailed($this->clock->now());
        $this->invoices->save($invoice);

        return $invoice;
    }
}
