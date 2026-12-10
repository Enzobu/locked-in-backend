<?php

namespace App\Payment\Domain\Entity;

use App\Catalog\Domain\Entity\Company;
use App\Payment\Domain\Enum\PayoutStatus;
use App\Payment\Domain\Service\CompanyRevenue;
use Doctrine\ORM\Mapping as ORM;

/**
 * Monthly payout of a company's share of the sales (#98).
 *
 * amount = sales - refunds (invoices and credit notes of the month, including
 * tax) - commission + amount carried over from the previous payout. Below the
 * minimum transfer, or negative (more refunds than sales), the amount is
 * carried over to the next payout instead of being transferred.
 */
#[ORM\Entity]
#[ORM\Table(name: 'payout')]
#[ORM\UniqueConstraint(name: 'uniq_payout_company_period', columns: ['company_id', 'period_start'])]
#[ORM\Index(name: 'idx_payout_status', columns: ['status'])]
class Payout
{
    // Smallest amount transferred: 1 €. Below, the amount waits for the next month.
    public const MINIMUM_TRANSFER_CENTS = 100;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Company $company;

    // First day of the month (display time zone), and first day of the next one.
    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $periodStart;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $periodEnd;

    #[ORM\Column(length: 3)]
    private string $currency;

    #[ORM\Column]
    private int $salesCents;

    #[ORM\Column]
    private int $refundsCents;

    #[ORM\Column]
    private int $commissionRateBasisPoints;

    #[ORM\Column]
    private int $commissionCents;

    #[ORM\Column]
    private int $carriedOverCents;

    #[ORM\Column]
    private int $amountCents;

    #[ORM\Column(length: 20, enumType: PayoutStatus::class)]
    private PayoutStatus $status;

    // Provider transfer ("tr_…") once paid.
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $transferId = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $failureReason = null;

    #[ORM\Column]
    private int $transferAttempts = 0;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    public function __construct(
        Company $company,
        \DateTimeImmutable $periodStart,
        \DateTimeImmutable $periodEnd,
        CompanyRevenue $revenue,
        int $commissionRateBasisPoints,
        int $carriedOverCents,
        \DateTimeImmutable $now,
    ) {
        $this->company = $company;
        $this->periodStart = $periodStart;
        $this->periodEnd = $periodEnd;
        $this->currency = $revenue->currency;
        $this->salesCents = $revenue->salesIncludingTaxCents;
        $this->refundsCents = $revenue->refundsIncludingTaxCents;
        $this->commissionRateBasisPoints = $commissionRateBasisPoints;
        $this->commissionCents = $revenue->commissionCents($commissionRateBasisPoints);
        $this->carriedOverCents = $carriedOverCents;
        $this->amountCents = $revenue->netIncludingTaxCents() - $this->commissionCents + $carriedOverCents;
        $this->status = $this->amountCents >= self::MINIMUM_TRANSFER_CENTS ? PayoutStatus::PENDING : PayoutStatus::CARRIED_OVER;
        $this->createdAt = $now;
    }

    public function isToTransfer(): bool
    {
        return in_array($this->status, PayoutStatus::toTransfer(), true);
    }

    /**
     * Idempotency key of the transfer: the same for every attempt, so a
     * retried request never pays twice.
     */
    public function transferKey(): string
    {
        return 'payout-'.(string) $this->id;
    }

    public function markPaid(string $transferId, \DateTimeImmutable $now): void
    {
        $this->status = PayoutStatus::PAID;
        $this->transferId = $transferId;
        $this->failureReason = null;
        $this->paidAt = $now;
        ++$this->transferAttempts;
    }

    public function markFailed(string $reason): void
    {
        $this->status = PayoutStatus::FAILED;
        $this->failureReason = mb_substr($reason, 0, 255);
        ++$this->transferAttempts;
    }

    /**
     * Amount the next payout takes over: the whole amount of a carried over
     * payout, nothing otherwise.
     */
    public function carriedOverToNext(): int
    {
        return $this->status === PayoutStatus::CARRIED_OVER ? $this->amountCents : 0;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCompany(): Company
    {
        return $this->company;
    }

    public function getPeriodStart(): \DateTimeImmutable
    {
        return $this->periodStart;
    }

    public function getPeriodEnd(): \DateTimeImmutable
    {
        return $this->periodEnd;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getSalesCents(): int
    {
        return $this->salesCents;
    }

    public function getRefundsCents(): int
    {
        return $this->refundsCents;
    }

    public function getCommissionRateBasisPoints(): int
    {
        return $this->commissionRateBasisPoints;
    }

    public function getCommissionCents(): int
    {
        return $this->commissionCents;
    }

    public function getCarriedOverCents(): int
    {
        return $this->carriedOverCents;
    }

    public function getAmountCents(): int
    {
        return $this->amountCents;
    }

    public function getStatus(): PayoutStatus
    {
        return $this->status;
    }

    public function getTransferId(): ?string
    {
        return $this->transferId;
    }

    public function getFailureReason(): ?string
    {
        return $this->failureReason;
    }

    public function getTransferAttempts(): int
    {
        return $this->transferAttempts;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }
}
