<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Device\Application\RegisterLockerDevice\RegisterLockerDevice;
use App\Device\Infrastructure\Api\DeviceHttpErrors;
use App\Device\Infrastructure\Api\Dto\Admin\RegisterLockerDeviceInput;
use App\Device\Infrastructure\Api\Provider\Admin\AdminLockerDeviceResources;
use App\Device\Infrastructure\Api\Resource\Admin\AdminLockerDeviceResource;

/**
 * POST /api/admin/locker-devices.
 *
 * @implements ProcessorInterface<RegisterLockerDeviceInput, AdminLockerDeviceResource>
 */
final class RegisterLockerDeviceProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly RegisterLockerDevice $registerDevice,
        private readonly AdminLockerDeviceResources $resources,
    ) {
    }

    /**
     * @param RegisterLockerDeviceInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminLockerDeviceResource
    {
        $credentials = DeviceHttpErrors::call(fn () => ($this->registerDevice)($data->toCommand()));

        return $this->resources->one($credentials->device, $credentials->secret);
    }
}
