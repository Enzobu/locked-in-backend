<?php

namespace App\Catalog\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Infrastructure\Api\Resource\Admin\AdminSpecificationResource;
use App\Catalog\Infrastructure\Doctrine\Repository\SpecificationRepository;
use App\Shared\Infrastructure\Api\PaginatedCollection;

/**
 * Reads the locker specifications (#89), with the number of lockers using
 * each one (one grouped query per page).
 *
 * @implements ProviderInterface<AdminSpecificationResource>
 */
final class AdminSpecificationProvider implements ProviderInterface
{
    public function __construct(
        private readonly SpecificationRepository $specifications,
        private readonly PaginatedCollection $paginatedCollection,
    ) {
    }

    /**
     * @return AdminSpecificationResource|iterable<AdminSpecificationResource>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if ($operation instanceof CollectionOperationInterface) {
            $search = PaginatedCollection::stringFilter($context, 'q');

            return $this->paginatedCollection->provideCounted($operation, $context, function (int $offset, ?int $limit) use ($search): array {
                $paginator = $this->specifications->paginateForAdmin($search, $offset, $limit);
                $specifications = iterator_to_array($paginator, false);

                return [$this->resources($specifications), \count($paginator)];
            });
        }

        $id = PaginatedCollection::id($uriVariables);
        $specification = $id !== null ? $this->specifications->findById($id) : null;

        return $specification !== null ? $this->resources([$specification])[0] : null;
    }

    /**
     * @param list<Specification> $specifications
     *
     * @return list<AdminSpecificationResource>
     */
    public function resources(array $specifications): array
    {
        $counts = $this->specifications->countLockersByIds(array_map(static fn (Specification $s) => (int) $s->getId(), $specifications));

        return array_map(
            static fn (Specification $s) => AdminSpecificationResource::fromEntity($s, $counts[(int) $s->getId()] ?? 0),
            $specifications,
        );
    }
}
