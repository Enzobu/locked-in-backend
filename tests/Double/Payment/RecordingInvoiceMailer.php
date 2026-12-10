<?php

namespace App\Tests\Double\Payment;

use App\Payment\Domain\Entity\Invoice;
use App\Payment\Domain\Port\InvoiceMailerInterface;

/**
 * Records the documents emailed, and fails on demand.
 */
final class RecordingInvoiceMailer implements InvoiceMailerInterface
{
    /** @var list<string> numbers of the documents sent */
    public array $sent = [];

    public bool $failing = false;

    public function send(Invoice $invoice): void
    {
        if ($this->failing) {
            throw new \RuntimeException('Mail server down.');
        }

        $this->sent[] = $invoice->getNumber();
    }
}
