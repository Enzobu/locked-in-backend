<?php

namespace App\Notification\Infrastructure\Api\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Notification\Infrastructure\Api\Resource\PushDeviceResource;

/**
 * DELETE /api/push-devices/{token}: never a 404, so the unregistration is
 * idempotent; UnregisterPushDevice only removes a token of the customer.
 *
 * @implements ProviderInterface<PushDeviceResource>
 */
final class PushDeviceTokenProvider implements ProviderInterface
{
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PushDeviceResource
    {
        return new PushDeviceResource(token: (string) ($uriVariables['token'] ?? ''));
    }
}
