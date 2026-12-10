<?php

namespace App\Catalog\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Catalog\Application\UpdateLocker\UpdateLocker;
use App\Catalog\Infrastructure\Api\CatalogHttpErrors;
use App\Catalog\Infrastructure\Api\Dto\Admin\UpdateLockerInput;
use App\Catalog\Infrastructure\Api\Resource\Admin\AdminLockerResource;
use App\Device\Application\DevicePresence;

/**
 * PATCH /api/admin/lockers/{id}.
 *
 * @implements ProcessorInterface<UpdateLockerInput, AdminLockerResource>
 */
final class UpdateLockerProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly DevicePresence $presence,
        private readonly ScopedCatalog $scoped,
        private readonly UpdateLocker $updateLocker,
    ) {
    }

    /**
     * @param UpdateLockerInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminLockerResource
    {
        $locker = $this->scoped->locker($uriVariables);
        $locker = CatalogHttpErrors::call(fn () => ($this->updateLocker)($locker, $data->toCommand()));

        return AdminLockerResource::fromEntity($locker, $this->presence);
    }
}
