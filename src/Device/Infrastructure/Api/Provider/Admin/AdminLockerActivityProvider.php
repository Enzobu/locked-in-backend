<?php

namespace App\Device\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Entity\LockerEvent;
use App\Device\Infrastructure\Api\Resource\Admin\AdminLockerActionResource;
use App\Device\Infrastructure\Api\Resource\Admin\AdminLockerEventResource;
use App\Device\Infrastructure\Doctrine\Admin\AdminLockerActivityQuery;
use App\Identity\Application\AdminScope;
use App\Shared\Infrastructure\Api\PaginatedCollection;

/**
 * Reads the actions and events of the lockers inside the user's scope (#61).
 *
 * @implements ProviderInterface<AdminLockerActionResource|AdminLockerEventResource>
 */
final class AdminLockerActivityProvider implements ProviderInterface
{
    public function __construct(
        private readonly AdminLockerActivityQuery $query,
        private readonly AdminScope $scope,
        private readonly PaginatedCollection $paginatedCollection,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $company = $this->scope->company();
        $events = $operation->getClass() === AdminLockerEventResource::class;

        if ($operation instanceof CollectionOperationInterface) {
            $lockerId = PaginatedCollection::intFilter($context, 'lockerId');

            return $events
                ? $this->paginatedCollection->provide(
                    $operation,
                    $context,
                    fn (int $offset, ?int $limit) => $this->query->paginateEvents(
                        $company,
                        $lockerId,
                        $offset,
                        $limit,
                        PaginatedCollection::stringFilter($context, 'type'),
                        PaginatedCollection::boolFilter($context, 'alerts'),
                    ),
                    static fn (LockerEvent $event) => AdminLockerEventResource::fromEntity($event),
                )
                : $this->paginatedCollection->provide(
                    $operation,
                    $context,
                    fn (int $offset, ?int $limit) => $this->query->paginateActions($company, $lockerId, $offset, $limit, PaginatedCollection::boolFilter($context, 'remote')),
                    static fn (LockerAction $action) => AdminLockerActionResource::fromEntity($action),
                );
        }

        $id = PaginatedCollection::id($uriVariables);
        if ($id === null) {
            return null;
        }

        if ($events) {
            $event = $this->query->findEvent($id, $company);

            return $event !== null ? AdminLockerEventResource::fromEntity($event) : null;
        }

        $action = $this->query->findAction($id, $company);

        return $action !== null ? AdminLockerActionResource::fromEntity($action) : null;
    }
}
