<?php

namespace App\Payment\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Catalog\Domain\Entity\Company;
use App\Payment\Application\Payout\PayoutAccounts;
use App\Payment\Infrastructure\Api\Admin\PayoutCompanies;
use App\Payment\Infrastructure\Api\Resource\Admin\AdminPayoutAccountResource;

/**
 * Payout account of the companies in scope (#98). A company that never
 * started the onboarding has the default commission and the not_created status.
 *
 * @implements ProviderInterface<AdminPayoutAccountResource>
 */
final class AdminPayoutAccountProvider implements ProviderInterface
{
    public function __construct(
        private readonly PayoutCompanies $companies,
        private readonly PayoutAccounts $accounts,
    ) {
    }

    /**
     * @return AdminPayoutAccountResource|list<AdminPayoutAccountResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array
    {
        if ($operation instanceof CollectionOperationInterface) {
            return array_map($this->resource(...), $this->companies->all());
        }

        return $this->resource($this->companies->fromUri($uriVariables));
    }

    private function resource(Company $company): AdminPayoutAccountResource
    {
        return AdminPayoutAccountResource::fromEntity($this->accounts->of($company));
    }
}
