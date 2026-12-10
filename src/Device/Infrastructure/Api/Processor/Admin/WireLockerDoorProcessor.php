<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Device\Application\WireLockerDoor\WireLockerDoor;
use App\Device\Infrastructure\Api\DeviceHttpErrors;
use App\Device\Infrastructure\Api\Dto\Admin\LockerDoorInput;
use App\Device\Infrastructure\Api\Resource\Admin\AdminLockerDoorResource;
use App\Device\Infrastructure\Doctrine\Admin\AdminLockerDeviceQuery;
use App\Identity\Application\AdminScope;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * PUT /api/admin/lockers/{id}/door.
 *
 * @implements ProcessorInterface<LockerDoorInput, AdminLockerDoorResource>
 */
final class WireLockerDoorProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AdminLockerDeviceQuery $query,
        private readonly AdminScope $scope,
        private readonly WireLockerDoor $wireLockerDoor,
    ) {
    }

    /**
     * @param LockerDoorInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminLockerDoorResource
    {
        $id = PaginatedCollection::id($uriVariables);
        $locker = ($id !== null ? $this->query->findLocker($id, $this->scope->company()) : null)
            ?? throw new NotFoundHttpException('Locker not found.');

        $locker = DeviceHttpErrors::call(fn () => ($this->wireLockerDoor)($locker, $data->toCommand()));

        return AdminLockerDoorResource::fromEntity($locker);
    }
}
