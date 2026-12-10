<?php

namespace App\Payment\Domain\Port;

use App\Payment\Domain\Entity\Invoice;

/**
 * Sends an invoice or a credit note to its customer by email, with the PDF
 * attached (#91). Implemented with Symfony Mailer: the email is queued
 * (Messenger) and sent by the worker.
 */
interface InvoiceMailerInterface
{
    public function send(Invoice $invoice): void;
}
