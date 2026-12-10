<?php

namespace App\Notification\Infrastructure\Api\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Notification\Domain\Repository\NotificationPreferencesRepositoryInterface;
use App\Notification\Infrastructure\Api\CurrentCustomer;
use App\Notification\Infrastructure\Api\Resource\NotificationPreferencesResource;

/**
 * GET /api/notification-preferences: the defaults (everything on) until the
 * customer changes them.
 *
 * @implements ProviderInterface<NotificationPreferencesResource>
 */
final class NotificationPreferencesProvider implements ProviderInterface
{
    public function __construct(
        private readonly NotificationPreferencesRepositoryInterface $preferences,
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): NotificationPreferencesResource
    {
        return NotificationPreferencesResource::fromEntity($this->preferences->findOneByCustomer($this->currentCustomer->get()));
    }
}
