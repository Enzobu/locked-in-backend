<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Device\Domain\Entity\LockerDevice;
use App\Device\Infrastructure\Api\Resource\Admin\AdminLockerDeviceResource;
use App\Device\Infrastructure\Doctrine\Admin\AdminLockerDeviceQuery;
use App\Identity\Application\AdminScope;
use App\Shared\Infrastructure\Api\PaginatedCollection;

/**
 * Reads the locker devices inside the user's scope (#61).
 *
 * @implements ProviderInterface<AdminLockerDeviceResource>
 */
final class AdminLockerDeviceProvider implements ProviderInterface
{
    public function __construct(
        private readonly AdminLockerDeviceQuery $query,
        private readonly AdminScope $scope,
        private readonly PaginatedCollection $paginatedCollection,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $company = $this->scope->company();

        if ($operation instanceof CollectionOperationInterface) {
            $lockerBayId = PaginatedCollection::intFilter($context, 'lockerBayId');
            $search = PaginatedCollection::stringFilter($context, 'q');

            return $this->paginatedCollection->provide(
                $operation,
                $context,
                fn (int $offset, ?int $limit) => $this->query->paginate($company, $lockerBayId, $search, $offset, $limit),
                static fn (LockerDevice $device) => AdminLockerDeviceResource::fromEntity($device),
            );
        }

        $id = PaginatedCollection::id($uriVariables);
        $device = $id !== null ? $this->query->findDevice($id, $company) : null;

        return $device !== null ? AdminLockerDeviceResource::fromEntity($device) : null;
    }
}
