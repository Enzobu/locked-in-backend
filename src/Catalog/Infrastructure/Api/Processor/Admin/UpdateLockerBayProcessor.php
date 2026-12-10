<?php

namespace App\Catalog\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Catalog\Application\UpdateLockerBay\UpdateLockerBay;
use App\Catalog\Infrastructure\Api\CatalogHttpErrors;
use App\Catalog\Infrastructure\Api\Dto\Admin\UpdateLockerBayInput;
use App\Catalog\Infrastructure\Api\Provider\Admin\AdminLockerBayResources;
use App\Catalog\Infrastructure\Api\Resource\Admin\AdminLockerBayResource;

/**
 * PATCH /api/admin/locker-bays/{id}.
 *
 * @implements ProcessorInterface<UpdateLockerBayInput, AdminLockerBayResource>
 */
final class UpdateLockerBayProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AdminLockerBayResources $resources,
        private readonly ScopedCatalog $scoped,
        private readonly UpdateLockerBay $updateLockerBay,
    ) {
    }

    /**
     * @param UpdateLockerBayInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminLockerBayResource
    {
        $lockerBay = $this->scoped->lockerBay($uriVariables);
        $lockerBay = CatalogHttpErrors::call(fn () => ($this->updateLockerBay)($lockerBay, $data->toCommand()));

        return $this->resources->one($lockerBay);
    }
}
