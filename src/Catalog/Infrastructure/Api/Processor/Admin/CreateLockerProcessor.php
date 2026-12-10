<?php

namespace App\Catalog\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Catalog\Application\CreateLocker\CreateLocker;
use App\Catalog\Infrastructure\Api\CatalogHttpErrors;
use App\Catalog\Infrastructure\Api\Dto\Admin\CreateLockerInput;
use App\Catalog\Infrastructure\Api\Resource\Admin\AdminLockerResource;
use App\Device\Application\DevicePresence;

/**
 * POST /api/admin/lockers.
 *
 * @implements ProcessorInterface<CreateLockerInput, AdminLockerResource>
 */
final class CreateLockerProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly DevicePresence $presence,
        private readonly CreateLocker $createLocker,
    ) {
    }

    /**
     * @param CreateLockerInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminLockerResource
    {
        $locker = CatalogHttpErrors::call(fn () => ($this->createLocker)($data->toCommand()));

        return AdminLockerResource::fromEntity($locker, $this->presence);
    }
}
