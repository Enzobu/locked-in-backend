<?php

namespace App\Notification\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Notification\Application\RegisterPushDevice\RegisterPushDevice;
use App\Notification\Infrastructure\Api\CurrentCustomer;
use App\Notification\Infrastructure\Api\Dto\RegisterPushDeviceInput;
use App\Notification\Infrastructure\Api\Dto\PushDeviceOutput;

/**
 * POST /api/push-devices.
 *
 * @implements ProcessorInterface<RegisterPushDeviceInput, PushDeviceOutput>
 */
final class RegisterPushDeviceProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly RegisterPushDevice $registerPushDevice,
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    /**
     * @param RegisterPushDeviceInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): PushDeviceOutput
    {
        return PushDeviceOutput::fromEntity(($this->registerPushDevice)($data->toCommand($this->currentCustomer->get())));
    }
}
