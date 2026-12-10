<?php

namespace App\Catalog\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Catalog\Infrastructure\Api\Resource\Admin\AdminLockerResource;
use App\Catalog\Infrastructure\Doctrine\Repository\LockerRepository;
use App\Device\Application\DevicePresence;
use App\Device\Domain\Enum\DoorState;
use App\Identity\Application\AdminScope;
use App\Shared\Infrastructure\Api\PaginatedCollection;

/**
 * Reads the lockers inside the user's scope (#61): an operator only sees the
 * lockers of its company, a locker of another company is not found.
 *
 * @implements ProviderInterface<AdminLockerResource>
 */
final class AdminLockerProvider implements ProviderInterface
{
    public function __construct(
        private readonly LockerRepository $lockers,
        private readonly AdminScope $scope,
        private readonly PaginatedCollection $paginatedCollection,
        private readonly DevicePresence $presence,
    ) {
    }

    /**
     * @return AdminLockerResource|iterable<AdminLockerResource>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $company = $this->scope->company();

        if ($operation instanceof CollectionOperationInterface) {
            $lockerBayId = PaginatedCollection::intFilter($context, 'lockerBayId');
            $status = LockerStatus::tryFrom((string) PaginatedCollection::stringFilter($context, 'status'));
            $search = PaginatedCollection::stringFilter($context, 'q');
            $doorState = DoorState::tryFrom((string) PaginatedCollection::stringFilter($context, 'doorState'));

            return $this->paginatedCollection->provide(
                $operation,
                $context,
                fn (int $offset, ?int $limit) => $this->lockers->paginateForAdmin($company, $lockerBayId, $status, $search, $offset, $limit, $doorState),
                fn (Locker $locker) => AdminLockerResource::fromEntity($locker, $this->presence),
            );
        }

        $id = PaginatedCollection::id($uriVariables);
        $locker = $id !== null ? $this->lockers->findOneForAdmin($id, $company) : null;

        return $locker !== null ? AdminLockerResource::fromEntity($locker, $this->presence) : null;
    }
}
