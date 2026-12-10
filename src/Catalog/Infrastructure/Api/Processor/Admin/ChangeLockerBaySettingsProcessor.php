<?php

namespace App\Catalog\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Catalog\Application\ChangeLockerBaySettings\ChangeLockerBaySettings;
use App\Catalog\Infrastructure\Api\CatalogHttpErrors;
use App\Catalog\Infrastructure\Api\Dto\Admin\LockerBaySettingsInput;
use App\Catalog\Infrastructure\Api\Provider\Admin\AdminLockerBayResources;
use App\Catalog\Infrastructure\Api\Resource\Admin\AdminLockerBayResource;

/**
 * PUT /api/admin/locker-bays/{id}/settings.
 *
 * @implements ProcessorInterface<LockerBaySettingsInput, AdminLockerBayResource>
 */
final class ChangeLockerBaySettingsProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AdminLockerBayResources $resources,
        private readonly ScopedCatalog $scoped,
        private readonly ChangeLockerBaySettings $changeSettings,
    ) {
    }

    /**
     * @param LockerBaySettingsInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminLockerBayResource
    {
        $lockerBay = $this->scoped->lockerBay($uriVariables);
        $lockerBay = CatalogHttpErrors::call(fn () => ($this->changeSettings)($lockerBay, $data->toCommand()));

        return $this->resources->one($lockerBay);
    }
}
