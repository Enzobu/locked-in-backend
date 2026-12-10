<?php

namespace App\Identity\Infrastructure\Api\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Identity\Infrastructure\Api\Resource\CustomerResource;
use App\Identity\Infrastructure\Security\CurrentCustomer;

/**
 * @implements ProviderInterface<CustomerResource>
 */
final class CurrentCustomerProvider implements ProviderInterface
{
    public function __construct(
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): CustomerResource
    {
        return CustomerResource::fromEntity($this->currentCustomer->get());
    }
}
