<?php

namespace App\Payment\Domain\Repository;

use App\Catalog\Domain\Entity\Company;
use App\Payment\Domain\Entity\Payout;

interface PayoutRepositoryInterface
{
    public function findByCompanyAndPeriod(Company $company, \DateTimeImmutable $periodStart): ?Payout;

    /**
     * The company's payout of the latest period.
     */
    public function findLatest(Company $company): ?Payout;

    /**
     * Payouts still to transfer (pending or failed), oldest first.
     *
     * @return list<Payout>
     */
    public function findToTransfer(int $limit = 100): array;

    public function save(Payout $payout): void;
}
