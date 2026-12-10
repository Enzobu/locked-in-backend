<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Device\Application\DeleteLockerDevice\DeleteLockerDevice;
use App\Device\Application\UpdateLockerDevice\UpdateLockerDevice;
use App\Device\Infrastructure\Api\DeviceHttpErrors;
use App\Device\Infrastructure\Api\Dto\Admin\UpdateLockerDeviceInput;
use App\Device\Infrastructure\Api\Provider\Admin\AdminLockerDeviceResources;
use App\Device\Infrastructure\Api\Resource\Admin\AdminLockerDeviceResource;
use App\Device\Infrastructure\Doctrine\Admin\AdminLockerDeviceQuery;
use App\Identity\Application\AdminScope;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * PATCH and DELETE /api/admin/locker-devices/{id} (#89).
 *
 * @implements ProcessorInterface<UpdateLockerDeviceInput|null, AdminLockerDeviceResource|null>
 */
final class ConfigureLockerDeviceProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AdminLockerDeviceQuery $query,
        private readonly AdminScope $scope,
        private readonly UpdateLockerDevice $updateDevice,
        private readonly DeleteLockerDevice $deleteDevice,
        private readonly AdminLockerDeviceResources $resources,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?AdminLockerDeviceResource
    {
        $id = PaginatedCollection::id($uriVariables);
        $device = ($id !== null ? $this->query->findDevice($id, $this->scope->company()) : null)
            ?? throw new NotFoundHttpException('Locker device not found.');

        if ($operation instanceof DeleteOperationInterface) {
            DeviceHttpErrors::call(fn () => ($this->deleteDevice)($device));

            return null;
        }

        \assert($data instanceof UpdateLockerDeviceInput);
        $device = DeviceHttpErrors::call(fn () => ($this->updateDevice)($device, $data->toCommand()));

        return $this->resources->one($device);
    }
}
