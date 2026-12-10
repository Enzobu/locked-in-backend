<?php

namespace App\Catalog\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Catalog\Application\CreateLockerBay\CreateLockerBay;
use App\Catalog\Infrastructure\Api\CatalogHttpErrors;
use App\Catalog\Infrastructure\Api\Dto\Admin\CreateLockerBayInput;
use App\Catalog\Infrastructure\Api\Provider\Admin\AdminLockerBayResources;
use App\Catalog\Infrastructure\Api\Resource\Admin\AdminLockerBayResource;

/**
 * POST /api/admin/locker-bays.
 *
 * @implements ProcessorInterface<CreateLockerBayInput, AdminLockerBayResource>
 */
final class CreateLockerBayProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AdminLockerBayResources $resources,
        private readonly CreateLockerBay $createLockerBay,
    ) {
    }

    /**
     * @param CreateLockerBayInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminLockerBayResource
    {
        $lockerBay = CatalogHttpErrors::call(fn () => ($this->createLockerBay)($data->toCommand()));

        return $this->resources->one($lockerBay);
    }
}
