<?php

namespace App\Catalog\Infrastructure\Api\Provider;

use App\Shared\Infrastructure\Api\PaginatedCollection;
use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Infrastructure\Api\Resource\LockerBayResource;
use App\Catalog\Infrastructure\Doctrine\Repository\LockerBayRepository;

/**
 * @implements ProviderInterface<LockerBayResource>
 */
final class LockerBayProvider implements ProviderInterface
{
    public function __construct(
        private readonly LockerBayRepository $bays,
        private readonly PaginatedCollection $paginatedCollection,
    ) {
    }

    /**
     * @return LockerBayResource|iterable<LockerBayResource>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if ($operation instanceof CollectionOperationInterface) {
            return $this->paginatedCollection->provide(
                $operation,
                $context,
                fn (int $offset, ?int $limit) => $this->bays->paginateForApi($offset, $limit),
                static fn (LockerBay $bay) => LockerBayResource::fromEntity($bay),
            );
        }

        $id = PaginatedCollection::id($uriVariables);
        $bay = $id !== null ? $this->bays->find($id) : null;

        return $bay !== null ? LockerBayResource::fromEntity($bay) : null;
    }
}
