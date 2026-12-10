<?php

namespace App\Catalog\Infrastructure\Api\Provider;

use App\Shared\Infrastructure\Api\PaginatedCollection;
use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Infrastructure\Api\Resource\SpecificationResource;
use App\Catalog\Infrastructure\Doctrine\Repository\SpecificationRepository;

/**
 * @implements ProviderInterface<SpecificationResource>
 */
final class SpecificationProvider implements ProviderInterface
{
    public function __construct(
        private readonly SpecificationRepository $specifications,
        private readonly PaginatedCollection $paginatedCollection,
    ) {
    }

    /**
     * @return SpecificationResource|iterable<SpecificationResource>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if ($operation instanceof CollectionOperationInterface) {
            return $this->paginatedCollection->provide(
                $operation,
                $context,
                fn (int $offset, ?int $limit) => $this->specifications->paginateForApi($offset, $limit),
                static fn (Specification $specification) => SpecificationResource::fromEntity($specification),
            );
        }

        $id = PaginatedCollection::id($uriVariables);
        $specification = $id !== null ? $this->specifications->find($id) : null;

        return $specification !== null ? SpecificationResource::fromEntity($specification) : null;
    }
}
