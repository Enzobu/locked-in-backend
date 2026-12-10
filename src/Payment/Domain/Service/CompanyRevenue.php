<?php

namespace App\Payment\Domain\Service;

use App\Shared\Domain\Money\Currency;

/**
 * Sales of a company over a period (#98): its invoices and credit notes
 * (refunds), from which the platform's commission and the company's share
 * are derived.
 *
 * The commission is a rate of the net sales including tax. Since every sale
 * has the same VAT rate, the split including tax is the split excluding tax.
 */
final readonly class CompanyRevenue
{
    public function __construct(
        public int $companyId,
        public string $currency,
        public int $invoiceCount,
        public int $creditNoteCount,
        public int $salesExcludingTaxCents,
        public int $salesVatCents,
        public int $salesIncludingTaxCents,
        public int $refundsExcludingTaxCents,
        public int $refundsVatCents,
        public int $refundsIncludingTaxCents,
    ) {
    }

    public static function none(int $companyId, string $currency = Currency::DEFAULT->value): self
    {
        return new self($companyId, $currency, 0, 0, 0, 0, 0, 0, 0, 0);
    }

    public function netExcludingTaxCents(): int
    {
        return $this->salesExcludingTaxCents - $this->refundsExcludingTaxCents;
    }

    public function netVatCents(): int
    {
        return $this->salesVatCents - $this->refundsVatCents;
    }

    public function netIncludingTaxCents(): int
    {
        return $this->salesIncludingTaxCents - $this->refundsIncludingTaxCents;
    }

    /**
     * Platform's commission, rounded half away from zero (negative when the
     * refunds exceed the sales: the commission is given back).
     */
    public function commissionCents(int $rateBasisPoints): int
    {
        return (int) round($this->netIncludingTaxCents() * $rateBasisPoints / 10000, 0, PHP_ROUND_HALF_UP);
    }

    public function companyShareCents(int $rateBasisPoints): int
    {
        return $this->netIncludingTaxCents() - $this->commissionCents($rateBasisPoints);
    }

    public function isEmpty(): bool
    {
        return $this->invoiceCount === 0 && $this->creditNoteCount === 0;
    }
}
