<?php

namespace App\Catalog\Infrastructure\Api\Provider;

use App\Shared\Infrastructure\Api\PaginatedCollection;
use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Infrastructure\Api\Resource\LockerResource;
use App\Catalog\Infrastructure\Doctrine\Repository\LockerRepository;

/**
 * Reads lockers. The collection can be narrowed to one bay with ?lockerBayId=.
 *
 * @implements ProviderInterface<LockerResource>
 */
final class LockerProvider implements ProviderInterface
{
    public const LOCKER_BAY_FILTER = 'lockerBayId';

    public function __construct(
        private readonly LockerRepository $lockers,
        private readonly PaginatedCollection $paginatedCollection,
    ) {
    }

    /**
     * @return LockerResource|iterable<LockerResource>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if ($operation instanceof CollectionOperationInterface) {
            $lockerBayId = self::lockerBayFilter($context['filters'][self::LOCKER_BAY_FILTER] ?? null);

            return $this->paginatedCollection->provide(
                $operation,
                $context,
                fn (int $offset, ?int $limit) => $this->lockers->paginateForApi($lockerBayId, $offset, $limit),
                static fn (Locker $locker) => LockerResource::fromEntity($locker),
            );
        }

        $id = PaginatedCollection::id($uriVariables);
        $locker = $id !== null ? $this->lockers->findById($id) : null;

        return $locker !== null ? LockerResource::fromEntity($locker) : null;
    }

    /**
     * Same rule as the former query extension: anything but digits is ignored.
     */
    private static function lockerBayFilter(mixed $value): ?int
    {
        if (!\is_string($value) || $value === '' || !ctype_digit($value)) {
            return null;
        }

        return (int) $value;
    }
}
