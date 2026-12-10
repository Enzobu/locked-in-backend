<?php

namespace App\Payment\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Identity\Application\AdminScope;
use App\Payment\Domain\Entity\Payout;
use App\Payment\Infrastructure\Api\Resource\Admin\AdminPayoutResource;
use App\Payment\Infrastructure\Doctrine\Repository\PayoutRepository;
use App\Shared\Infrastructure\Api\PaginatedCollection;

/**
 * @implements ProviderInterface<AdminPayoutResource>
 */
final class AdminPayoutProvider implements ProviderInterface
{
    public function __construct(
        private readonly PayoutRepository $payouts,
        private readonly AdminScope $scope,
        private readonly PaginatedCollection $paginatedCollection,
    ) {
    }

    /**
     * @return AdminPayoutResource|iterable<AdminPayoutResource>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $company = $this->scope->company();

        if ($operation instanceof CollectionOperationInterface) {
            $companyId = PaginatedCollection::intFilter($context, 'companyId');

            return $this->paginatedCollection->provide(
                $operation,
                $context,
                fn (int $offset, ?int $limit) => $this->payouts->paginateForAdmin($company, $companyId, $offset, $limit),
                static fn (Payout $payout) => AdminPayoutResource::fromEntity($payout),
            );
        }

        $id = PaginatedCollection::id($uriVariables);
        $payout = $id !== null ? $this->payouts->findOneForAdmin($id, $company) : null;

        return $payout !== null ? AdminPayoutResource::fromEntity($payout) : null;
    }
}
