<?php

namespace App\Payment\Domain\Enum;

/**
 * Kind of accounting document (#91): an invoice, or a credit note that
 * cancels all or part of an invoice (refund).
 */
enum InvoiceType: string
{
    case INVOICE = 'invoice';
    case CREDIT_NOTE = 'credit_note';

    /**
     * Prefix of the number series ("FA-2026-000001", "AV-2026-000001"). Each
     * kind has its own continuous series, restarted every calendar year.
     */
    public function seriesPrefix(): string
    {
        return match ($this) {
            self::INVOICE => 'FA',
            self::CREDIT_NOTE => 'AV',
        };
    }
}
