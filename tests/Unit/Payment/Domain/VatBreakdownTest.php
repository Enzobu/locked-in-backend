<?php

namespace App\Tests\Unit\Payment\Domain;

use App\Payment\Domain\Service\VatBreakdown;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VatBreakdownTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, int, int}>
     */
    public static function amounts(): iterable
    {
        yield '24 € at 20 %' => [2400, 2000, 2000, 400];
        yield '10 € at 20 %: 8.333… rounded down' => [1000, 2000, 833, 167];
        yield '0.50 € at 20 %: 0.4166… rounded down' => [50, 2000, 42, 8];
        yield '0.03 € at 20 %: 0.025 rounded half up' => [3, 2000, 3, 0];
        yield '1 cent' => [1, 2000, 1, 0];
        yield 'zero' => [0, 2000, 0, 0];
        yield '10 € at 5.5 %' => [1000, 550, 948, 52];
        yield 'no VAT' => [1234, 0, 1234, 0];
    }

    #[DataProvider('amounts')]
    public function testTheAmountExcludingTaxIsRoundedAndTheVatIsTheDifference(int $includingTax, int $rate, int $excludingTax, int $vat): void
    {
        $amounts = VatBreakdown::fromIncludingTax($includingTax, $rate);

        self::assertSame($excludingTax, $amounts->excludingTaxCents);
        self::assertSame($vat, $amounts->vatCents);
        self::assertSame($includingTax, $amounts->excludingTaxCents + $amounts->vatCents);
        self::assertSame($rate, $amounts->rateBasisPoints);
    }

    public function testANegativeAmountIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        VatBreakdown::fromIncludingTax(-1, 2000);
    }

    public function testARateAbove100PercentIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        VatBreakdown::fromIncludingTax(100, 10001);
    }
}
