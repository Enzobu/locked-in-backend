<?php

namespace App\Catalog\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Catalog\Infrastructure\Api\Resource\Admin\AdminLockerBayResource;
use App\Catalog\Infrastructure\Doctrine\Repository\LockerBayRepository;
use App\Identity\Application\AdminScope;
use App\Shared\Infrastructure\Api\PaginatedCollection;

/**
 * Reads the locker bays inside the user's scope (#61): an operator only sees
 * the bays of its company, a bay of another company is not found.
 *
 * @implements ProviderInterface<AdminLockerBayResource>
 */
final class AdminLockerBayProvider implements ProviderInterface
{
    public function __construct(
        private readonly LockerBayRepository $lockerBays,
        private readonly AdminScope $scope,
        private readonly PaginatedCollection $paginatedCollection,
        private readonly AdminLockerBayResources $resources,
    ) {
    }

    /**
     * @return AdminLockerBayResource|iterable<AdminLockerBayResource>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $company = $this->scope->company();

        if ($operation instanceof CollectionOperationInterface) {
            $companyId = PaginatedCollection::intFilter($context, 'companyId');
            $search = PaginatedCollection::stringFilter($context, 'q');

            return $this->paginatedCollection->provideCounted($operation, $context, function (int $offset, ?int $limit) use ($company, $companyId, $search): array {
                $paginator = $this->lockerBays->paginateForAdmin($company, $companyId, $search, $offset, $limit);

                return [$this->resources->many(iterator_to_array($paginator, false)), \count($paginator)];
            });
        }

        $id = PaginatedCollection::id($uriVariables);
        $lockerBay = $id !== null ? $this->lockerBays->findOneForAdmin($id, $company) : null;

        return $lockerBay !== null ? $this->resources->one($lockerBay) : null;
    }
}
