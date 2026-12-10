<?php

namespace App\Payment\Domain\Service;

/**
 * Amounts excluding tax, VAT and including tax of a price (#91). Prices are
 * set and paid including tax (sales to consumers): the amount excluding tax
 * is derived, rounded to the cent (half up), and the VAT is the difference,
 * so that excluding tax + VAT always equals the amount paid.
 */
final readonly class VatBreakdown
{
    private function __construct(
        public int $excludingTaxCents,
        public int $vatCents,
        public int $includingTaxCents,
        // VAT rate in basis points: 2000 = 20 %.
        public int $rateBasisPoints,
    ) {
    }

    public static function fromIncludingTax(int $includingTaxCents, int $rateBasisPoints): self
    {
        if ($includingTaxCents < 0) {
            throw new \InvalidArgumentException('An amount including tax cannot be negative.');
        }
        if ($rateBasisPoints < 0 || $rateBasisPoints > 10000) {
            throw new \InvalidArgumentException('A VAT rate is between 0 and 10000 basis points.');
        }

        $divisor = 10000 + $rateBasisPoints;
        $excludingTax = intdiv($includingTaxCents * 10000 * 2 + $divisor, $divisor * 2);

        return new self($excludingTax, $includingTaxCents - $excludingTax, $includingTaxCents, $rateBasisPoints);
    }

    /**
     * The rate as a percentage string ("20", "5.5").
     */
    public function ratePercent(): string
    {
        return rtrim(rtrim(number_format($this->rateBasisPoints / 100, 2, '.', ''), '0'), '.');
    }
}
