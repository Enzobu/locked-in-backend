<?php

namespace App\Payment\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Payment\Application\ChangeCommission\ChangeCommission;
use App\Payment\Application\RefreshPayoutAccount\RefreshPayoutAccount;
use App\Payment\Application\StartPayoutOnboarding\StartPayoutOnboarding;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Infrastructure\Api\Admin\PayoutCompanies;
use App\Payment\Infrastructure\Api\Dto\Admin\ChangeCommissionInput;
use App\Payment\Infrastructure\Api\Dto\Admin\OnboardingLinkOutput;
use App\Payment\Infrastructure\Api\Resource\Admin\AdminPayoutAccountResource;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Actions on the payout account of a company in scope (#98): onboarding link,
 * status refresh, commission (admin only, checked by the operation).
 *
 * @implements ProcessorInterface<ChangeCommissionInput|null, AdminPayoutAccountResource|OnboardingLinkOutput>
 */
final class PayoutAccountProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly PayoutCompanies $companies,
        private readonly StartPayoutOnboarding $startOnboarding,
        private readonly RefreshPayoutAccount $refresh,
        private readonly ChangeCommission $changeCommission,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminPayoutAccountResource|OnboardingLinkOutput
    {
        $company = $this->companies->fromUri($uriVariables);

        if ($data instanceof ChangeCommissionInput) {
            return AdminPayoutAccountResource::fromEntity(($this->changeCommission)($company, (int) $data->commissionRateBasisPoints));
        }

        try {
            if ($operation->getName() === 'api_admin_payout_accounts_onboarding') {
                $link = ($this->startOnboarding)($company);

                return new OnboardingLinkOutput($link->url, $link->expiresAt);
            }

            return AdminPayoutAccountResource::fromEntity(($this->refresh)($company));
        } catch (PaymentGatewayFailure $e) {
            $this->logger->error('Payout account of company {id}: {error}', ['id' => $company->getId(), 'error' => $e->getMessage()]);

            throw $e->providerUnavailable
                ? new ServiceUnavailableHttpException(30, 'The payment provider is unavailable, try again later.', $e)
                : new HttpException(Response::HTTP_BAD_GATEWAY, 'The payment provider refused the request.', $e);
        }
    }
}
