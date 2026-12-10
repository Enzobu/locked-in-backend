<?php

namespace App\Payment\Application\Payout;

use App\Catalog\Domain\Entity\Company;
use App\Payment\Domain\Entity\PayoutAccount;
use App\Payment\Domain\Enum\PayoutAccountStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PayoutGatewayInterface;
use App\Payment\Domain\Repository\PayoutAccountRepositoryInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Payout account of a company (#98): created on first use with the default
 * commission, its status read back from the provider.
 */
final class PayoutAccounts
{
    public function __construct(
        private readonly PayoutAccountRepositoryInterface $accounts,
        private readonly PayoutGatewayInterface $gateway,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * The company's account, or a new unsaved one (not created at the provider).
     */
    public function of(Company $company): PayoutAccount
    {
        return $this->accounts->findByCompany($company) ?? new PayoutAccount($company, $this->clock->now());
    }

    /**
     * Reads the status of the connected account from the provider and saves
     * it. An account not created yet is left as is.
     *
     * @throws PaymentGatewayFailure
     */
    public function refresh(PayoutAccount $account): PayoutAccount
    {
        $providerAccountId = $account->getProviderAccountId();
        if ($providerAccountId === null) {
            return $account;
        }

        $status = $this->gateway->accountStatus($providerAccountId);
        if ($status !== $account->getStatus() && $status !== PayoutAccountStatus::NOT_CREATED) {
            $account->updateStatus($status, $this->clock->now());
            $this->accounts->save($account);
        }

        return $account;
    }
}
