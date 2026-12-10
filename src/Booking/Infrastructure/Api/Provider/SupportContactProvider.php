<?php

namespace App\Booking\Infrastructure\Api\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Booking\Infrastructure\Api\Resource\SupportContactResource;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Support contact details, from SUPPORT_EMAIL and SUPPORT_PHONE (#99).
 *
 * @implements ProviderInterface<SupportContactResource>
 */
final class SupportContactProvider implements ProviderInterface
{
    public function __construct(
        #[Autowire(env: 'SUPPORT_EMAIL')]
        private readonly string $email,
        #[Autowire(env: 'SUPPORT_PHONE')]
        private readonly string $phone,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): SupportContactResource
    {
        return new SupportContactResource(trim($this->email), trim($this->phone) !== '' ? trim($this->phone) : null);
    }
}
