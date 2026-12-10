<?php

namespace App\Notification\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Notification\Application\UnregisterPushDevice\UnregisterPushDevice;
use App\Notification\Infrastructure\Api\CurrentCustomer;
use App\Notification\Infrastructure\Api\Resource\PushDeviceResource;

/**
 * DELETE /api/push-devices/{token}.
 *
 * @implements ProcessorInterface<PushDeviceResource, null>
 */
final class UnregisterPushDeviceProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly UnregisterPushDevice $unregisterPushDevice,
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    /**
     * @param PushDeviceResource $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        ($this->unregisterPushDevice)($this->currentCustomer->get(), $data->token);

        return null;
    }
}
