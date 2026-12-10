<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Device\Infrastructure\Api\Resource\Admin\AdminLockerDoorResource;
use App\Device\Infrastructure\Doctrine\Admin\AdminLockerDeviceQuery;
use App\Identity\Application\AdminScope;
use App\Shared\Infrastructure\Api\PaginatedCollection;

/**
 * GET /api/admin/lockers/{id}/door, inside the user's scope.
 *
 * @implements ProviderInterface<AdminLockerDoorResource>
 */
final class AdminLockerDoorProvider implements ProviderInterface
{
    public function __construct(
        private readonly AdminLockerDeviceQuery $query,
        private readonly AdminScope $scope,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?AdminLockerDoorResource
    {
        $id = PaginatedCollection::id($uriVariables);
        $locker = $id !== null ? $this->query->findLocker($id, $this->scope->company()) : null;

        return $locker !== null ? AdminLockerDoorResource::fromEntity($locker) : null;
    }
}
