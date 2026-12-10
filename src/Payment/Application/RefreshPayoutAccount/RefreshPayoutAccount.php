<?php

namespace App\Payment\Application\RefreshPayoutAccount;

use App\Catalog\Domain\Entity\Company;
use App\Payment\Application\Payout\PayoutAccounts;
use App\Payment\Domain\Entity\PayoutAccount;
use App\Payment\Domain\Exception\PaymentGatewayFailure;

/**
 * Reads the status of a company's payout account from the provider (#98),
 * typically when the company comes back from the onboarding.
 */
final class RefreshPayoutAccount
{
    public function __construct(
        private readonly PayoutAccounts $payoutAccounts,
    ) {
    }

    /**
     * @throws PaymentGatewayFailure
     */
    public function __invoke(Company $company): PayoutAccount
    {
        return $this->payoutAccounts->refresh($this->payoutAccounts->of($company));
    }
}
