<?php

namespace App\Catalog\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Catalog\Application\UpdateLocker\UpdateLocker;
use App\Catalog\Infrastructure\Api\CatalogHttpErrors;
use App\Catalog\Infrastructure\Api\Dto\Admin\LockerPriceInput;
use App\Catalog\Infrastructure\Api\Resource\Admin\AdminLockerResource;
use App\Device\Application\DevicePresence;

/**
 * PUT /api/admin/lockers/{id}/price: the price alone, open to operators on
 * the lockers of their company.
 *
 * @implements ProcessorInterface<LockerPriceInput, AdminLockerResource>
 */
final class ChangeLockerPriceProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly DevicePresence $presence,
        private readonly ScopedCatalog $scoped,
        private readonly UpdateLocker $updateLocker,
    ) {
    }

    /**
     * @param LockerPriceInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminLockerResource
    {
        $locker = $this->scoped->locker($uriVariables);
        $locker = CatalogHttpErrors::call(fn () => ($this->updateLocker)($locker, $data->toCommand()));

        return AdminLockerResource::fromEntity($locker, $this->presence);
    }
}
