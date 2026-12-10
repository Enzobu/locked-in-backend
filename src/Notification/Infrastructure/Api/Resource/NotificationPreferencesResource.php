<?php

namespace App\Notification\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Notification\Domain\Entity\NotificationPreferences;
use App\Notification\Infrastructure\Api\Dto\UpdateNotificationPreferencesInput;
use App\Notification\Infrastructure\Api\Processor\UpdateNotificationPreferencesProcessor;
use App\Notification\Infrastructure\Api\Provider\NotificationPreferencesProvider;

/**
 * The push notifications the authenticated customer accepts (#93). Every
 * category is on until the customer turns it off. The emails are
 * transactional and not concerned.
 */
#[ApiResource(
    shortName: 'NotificationPreferences',
    operations: [
        new Get(
            uriTemplate: '/notification-preferences',
            name: 'api_notification_preferences_get',
            security: "is_granted('ROLE_CUSTOMER')",
            provider: NotificationPreferencesProvider::class,
            openapi: new OpenApiOperation(
                summary: 'Get the push notification preferences',
                description: 'reservationReminders: end-of-reservation reminders (15 minutes before the end, at the end, overtime started). reservationUpdates: payment confirmed, cancellation and refund. Both default to true.',
            ),
        ),
        new Patch(
            uriTemplate: '/notification-preferences',
            name: 'api_notification_preferences_update',
            security: "is_granted('ROLE_CUSTOMER')",
            input: UpdateNotificationPreferencesInput::class,
            inputFormats: ['json' => ['application/merge-patch+json', 'application/json']],
            read: false,
            processor: UpdateNotificationPreferencesProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(
                summary: 'Change the push notification preferences',
                description: 'Absent or null fields are left unchanged. The emails (receipt, reminder, overtime, cancellation) are always sent.',
            ),
        ),
    ],
    outputFormats: ['json' => ['application/json'], 'jsonld' => ['application/ld+json']],
)]
final class NotificationPreferencesResource
{
    public function __construct(
        public readonly bool $reservationReminders = true,
        public readonly bool $reservationUpdates = true,
    ) {
    }

    public static function fromEntity(?NotificationPreferences $preferences): self
    {
        return $preferences === null ? new self() : new self(
            reservationReminders: $preferences->hasReservationReminders(),
            reservationUpdates: $preferences->hasReservationUpdates(),
        );
    }
}
