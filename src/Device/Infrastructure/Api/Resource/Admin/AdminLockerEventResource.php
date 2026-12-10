<?php

namespace App\Device\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Device\Domain\Entity\LockerEvent;
use App\Device\Infrastructure\Api\Dto\Admin\ActivityLockerReference;
use App\Device\Infrastructure\Api\Provider\Admin\AdminLockerActivityProvider;

/**
 * Event reported by a locker or its board (command journey, door opened or
 * closed, board offline or back, alerts: #72), as read by the back office,
 * most recent first.
 */
#[ApiResource(
    shortName: 'AdminLockerEvent',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/locker-events',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminLockerActivityProvider::class,
            openapi: new OpenApiOperation(
                summary: 'List the locker events in scope, most recent first',
                parameters: [
                    new Parameter(name: 'lockerId', in: 'query', description: 'Only the events of this locker.', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'type', in: 'query', description: 'Only the events of this type (door_opened, device_offline, alert_door_forced…).', required: false, schema: ['type' => 'string']),
                    new Parameter(name: 'alerts', in: 'query', description: 'true: only the alerts (alert_door_forced, alert_door_left_open).', required: false, schema: ['type' => 'boolean']),
                ],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Get(
            uriTemplate: '/admin/locker-events/{id}',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminLockerActivityProvider::class,
            openapi: new OpenApiOperation(summary: 'Get a locker event in scope', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminLockerEventResource
{
    /**
     * @param array<string, mixed>|null $payload
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?string $type = null,
        public readonly ?ActivityLockerReference $locker = null,
        public readonly ?int $reservationId = null,
        public readonly ?array $payload = null,
        public readonly ?\DateTimeImmutable $occurredAt = null,
    ) {
    }

    public static function fromEntity(LockerEvent $event): self
    {
        $locker = $event->getLocker();

        return new self(
            id: $event->getId(),
            type: $event->getType()?->value,
            locker: $locker !== null ? ActivityLockerReference::fromEntity($locker) : null,
            reservationId: $event->getReservation()?->getId(),
            payload: $event->getPayload(),
            occurredAt: $event->getOccurredAt(),
        );
    }
}
