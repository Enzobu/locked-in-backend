<?php

namespace App\Tests\Unit\Payment\Domain;

use App\Catalog\Domain\Entity\Company;
use App\Payment\Domain\Entity\Payout;
use App\Payment\Domain\Enum\PayoutStatus;
use App\Payment\Domain\Service\CompanyRevenue;
use PHPUnit\Framework\TestCase;

/**
 * Amount of a monthly payout (#98): net sales minus the commission, plus
 * what the previous payout carried over.
 */
final class PayoutTest extends TestCase
{
    public function testTheCompanyGetsTheNetSalesMinusTheCommission(): void
    {
        $payout = $this->payout($this->revenue(sales: 10000, refunds: 2000), commission: 1500, carriedOver: 0);

        self::assertSame(1200, $payout->getCommissionCents());
        self::assertSame(6800, $payout->getAmountCents());
        self::assertSame(PayoutStatus::PENDING, $payout->getStatus());
        self::assertTrue($payout->isToTransfer());
        self::assertSame(0, $payout->carriedOverToNext());
    }

    public function testAnAmountBelowTheMinimumIsCarriedOver(): void
    {
        $payout = $this->payout($this->revenue(sales: 100, refunds: 0), commission: 1500, carriedOver: 0);

        self::assertSame(85, $payout->getAmountCents());
        self::assertSame(PayoutStatus::CARRIED_OVER, $payout->getStatus());
        self::assertFalse($payout->isToTransfer());
        self::assertSame(85, $payout->carriedOverToNext());
    }

    public function testMoreRefundsThanSalesGiveTheCommissionBackAndCarryTheDebt(): void
    {
        $payout = $this->payout($this->revenue(sales: 0, refunds: 2400), commission: 1500, carriedOver: 0);

        self::assertSame(-360, $payout->getCommissionCents());
        self::assertSame(-2040, $payout->getAmountCents());
        self::assertSame(PayoutStatus::CARRIED_OVER, $payout->getStatus());

        $next = $this->payout($this->revenue(sales: 4800, refunds: 0), commission: 1500, carriedOver: $payout->carriedOverToNext());
        self::assertSame(-2040, $next->getCarriedOverCents());
        self::assertSame(4080 - 2040, $next->getAmountCents());
    }

    public function testTheTransferOutcomeIsRecorded(): void
    {
        $payout = $this->payout($this->revenue(sales: 10000, refunds: 0), commission: 1500, carriedOver: 0);

        $payout->markFailed('balance_insufficient');
        self::assertSame(PayoutStatus::FAILED, $payout->getStatus());
        self::assertTrue($payout->isToTransfer());

        $payout->markPaid('tr_1', new \DateTimeImmutable('2027-01-02'));
        self::assertSame(PayoutStatus::PAID, $payout->getStatus());
        self::assertNull($payout->getFailureReason());
        self::assertSame(2, $payout->getTransferAttempts());
        self::assertFalse($payout->isToTransfer());
    }

    private function revenue(int $sales, int $refunds): CompanyRevenue
    {
        return new CompanyRevenue(1, 'eur', 1, 1, intdiv($sales * 5, 6), $sales - intdiv($sales * 5, 6), $sales, intdiv($refunds * 5, 6), $refunds - intdiv($refunds * 5, 6), $refunds);
    }

    private function payout(CompanyRevenue $revenue, int $commission, int $carriedOver): Payout
    {
        return new Payout(new Company(), new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2027-01-01'), $revenue, $commission, $carriedOver, new \DateTimeImmutable('2027-01-01'));
    }
}
