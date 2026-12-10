<?php

namespace App\Payment\Domain\Entity;

use App\Catalog\Domain\Entity\Company;
use App\Payment\Domain\Enum\PayoutAccountStatus;
use Doctrine\ORM\Mapping as ORM;

/**
 * How a company operating lockers is paid its share of the sales (#98): its
 * connected account at the payment provider (Stripe Connect Express) and the
 * platform's commission.
 *
 * Kept in the Payment module rather than on Company: the catalog does not
 * need to know how companies are paid.
 */
#[ORM\Entity]
#[ORM\Table(name: 'payout_account')]
#[ORM\UniqueConstraint(name: 'uniq_payout_account_company', columns: ['company_id'])]
#[ORM\UniqueConstraint(name: 'uniq_payout_account_provider', columns: ['provider_account_id'])]
class PayoutAccount
{
    // Platform's commission when none was negotiated: 15 % of the sales,
    // refunds deducted (decision of #98, docs/invoicing.md).
    public const DEFAULT_COMMISSION_BASIS_POINTS = 1500;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Company $company;

    // Connected account ("acct_…"), null until the onboarding starts.
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $providerAccountId = null;

    #[ORM\Column(length: 20, enumType: PayoutAccountStatus::class)]
    private PayoutAccountStatus $status = PayoutAccountStatus::NOT_CREATED;

    #[ORM\Column]
    private int $commissionRateBasisPoints = self::DEFAULT_COMMISSION_BASIS_POINTS;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(Company $company, \DateTimeImmutable $now)
    {
        $this->company = $company;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function attachProviderAccount(string $providerAccountId, \DateTimeImmutable $now): void
    {
        $this->providerAccountId = $providerAccountId;
        if ($this->status === PayoutAccountStatus::NOT_CREATED) {
            $this->status = PayoutAccountStatus::ONBOARDING;
        }
        $this->updatedAt = $now;
    }

    public function updateStatus(PayoutAccountStatus $status, \DateTimeImmutable $now): void
    {
        $this->status = $status;
        $this->updatedAt = $now;
    }

    public function changeCommission(int $rateBasisPoints, \DateTimeImmutable $now): void
    {
        if ($rateBasisPoints < 0 || $rateBasisPoints > 10000) {
            throw new \InvalidArgumentException('A commission is between 0 and 10000 basis points.');
        }

        $this->commissionRateBasisPoints = $rateBasisPoints;
        $this->updatedAt = $now;
    }

    public function canReceiveTransfers(): bool
    {
        return $this->providerAccountId !== null && $this->status === PayoutAccountStatus::ACTIVE;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCompany(): Company
    {
        return $this->company;
    }

    public function getProviderAccountId(): ?string
    {
        return $this->providerAccountId;
    }

    public function getStatus(): PayoutAccountStatus
    {
        return $this->status;
    }

    public function getCommissionRateBasisPoints(): int
    {
        return $this->commissionRateBasisPoints;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
