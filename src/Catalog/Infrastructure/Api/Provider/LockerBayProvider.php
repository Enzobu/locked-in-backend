<?php

namespace App\Catalog\Infrastructure\Api\Provider;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Catalog\Infrastructure\Api\CatalogHttpErrors;
use App\Catalog\Infrastructure\Api\Resource\LockerBayResource;
use App\Shared\Infrastructure\Api\PaginatedCollection;

/**
 * Searches the locker bays, or reads one, with their stock of lockers (#94).
 *
 * @implements ProviderInterface<LockerBayResource>
 */
final class LockerBayProvider implements ProviderInterface
{
    public function __construct(
        private readonly LockerBayStockReader $reader,
        private readonly PaginatedCollection $paginatedCollection,
    ) {
    }

    /**
     * @return LockerBayResource|iterable<LockerBayResource>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if ($operation instanceof CollectionOperationInterface) {
            $search = CatalogHttpErrors::call(fn () => $this->reader->searchFor($context));

            return $this->paginatedCollection->provideCounted(
                $operation,
                $context,
                fn (int $offset, ?int $limit): array => $this->reader->read($search, $offset, $limit),
            );
        }

        $id = PaginatedCollection::id($uriVariables);
        if ($id === null) {
            return null;
        }

        $search = CatalogHttpErrors::call(fn () => $this->reader->searchFor($context, $id));

        return $this->reader->read($search, 0, 1)[0][0] ?? null;
    }
}
