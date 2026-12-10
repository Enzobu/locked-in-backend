<?php

namespace App\Notification\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Notification\Application\UpdateNotificationPreferences\UpdateNotificationPreferences;
use App\Notification\Infrastructure\Api\CurrentCustomer;
use App\Notification\Infrastructure\Api\Dto\UpdateNotificationPreferencesInput;
use App\Notification\Infrastructure\Api\Resource\NotificationPreferencesResource;

/**
 * PATCH /api/notification-preferences.
 *
 * @implements ProcessorInterface<UpdateNotificationPreferencesInput, NotificationPreferencesResource>
 */
final class UpdateNotificationPreferencesProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly UpdateNotificationPreferences $updateNotificationPreferences,
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    /**
     * @param UpdateNotificationPreferencesInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): NotificationPreferencesResource
    {
        return NotificationPreferencesResource::fromEntity(
            ($this->updateNotificationPreferences)($data->toCommand($this->currentCustomer->get())),
        );
    }
}
