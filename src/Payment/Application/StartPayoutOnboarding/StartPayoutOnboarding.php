<?php

namespace App\Payment\Application\StartPayoutOnboarding;

use App\Catalog\Domain\Entity\Company;
use App\Payment\Application\Payout\PayoutAccounts;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\OnboardingLink;
use App\Payment\Domain\Port\PayoutGatewayInterface;
use App\Payment\Domain\Repository\PayoutAccountRepositoryInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Starts (or resumes) the onboarding of a company to the payouts (#98): its
 * connected account is created at the provider on the first call, then a new
 * onboarding link is returned on each call (links are short-lived and single
 * use). The link brings the company back to the back office.
 */
final class StartPayoutOnboarding
{
    private const DEFAULT_COUNTRY = 'FR';

    public function __construct(
        private readonly PayoutAccounts $payoutAccounts,
        private readonly PayoutAccountRepositoryInterface $accounts,
        private readonly PayoutGatewayInterface $gateway,
        private readonly ClockInterface $clock,
        #[Autowire(env: 'BACKOFFICE_APP_URL')]
        private readonly string $backOfficeUrl,
    ) {
    }

    /**
     * @throws PaymentGatewayFailure
     */
    public function __invoke(Company $company): OnboardingLink
    {
        $account = $this->payoutAccounts->of($company);

        $providerAccountId = $account->getProviderAccountId();
        if ($providerAccountId === null) {
            $providerAccountId = $this->gateway->createAccount(
                (string) $company->getName(),
                self::country($company),
                sprintf('payout-account-company-%d', (int) $company->getId()),
            );
            $account->attachProviderAccount($providerAccountId, $this->clock->now());
            $this->accounts->save($account);
        }

        $base = sprintf('%s/companies/%d/payouts', rtrim($this->backOfficeUrl, '/'), (int) $company->getId());

        return $this->gateway->onboardingLink($providerAccountId, $base.'?onboarding=refresh', $base.'?onboarding=return');
    }

    private static function country(Company $company): string
    {
        $country = strtoupper(trim((string) $company->getAddress()?->getCountry()));

        return preg_match('/^[A-Z]{2}$/', $country) === 1 ? $country : self::DEFAULT_COUNTRY;
    }
}
