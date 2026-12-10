<?php

namespace App\Payment\Application\ChangeCommission;

use App\Catalog\Domain\Entity\Company;
use App\Payment\Application\Payout\PayoutAccounts;
use App\Payment\Domain\Entity\PayoutAccount;
use App\Payment\Domain\Repository\PayoutAccountRepositoryInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Sets the platform's commission on a company's sales (#98). Applies to the
 * payouts created afterwards; a payout keeps the rate it was computed with.
 */
final class ChangeCommission
{
    public function __construct(
        private readonly PayoutAccounts $payoutAccounts,
        private readonly PayoutAccountRepositoryInterface $accounts,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(Company $company, int $rateBasisPoints): PayoutAccount
    {
        $account = $this->payoutAccounts->of($company);
        $account->changeCommission($rateBasisPoints, $this->clock->now());
        $this->accounts->save($account);

        return $account;
    }
}
