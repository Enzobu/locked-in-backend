<?php

namespace App\Booking\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Booking\Infrastructure\Api\Dto\Admin\AdminTimelineEntry;
use App\Booking\Infrastructure\Api\Provider\Admin\AdminReservationTimelineProvider;

/**
 * Chronology of a reservation in scope (#88): lifecycle, audit trail of the
 * actions (who, when, why), locker opening attempts and incidents.
 */
#[ApiResource(
    shortName: 'AdminReservationTimeline',
    operations: [
        new Get(
            uriTemplate: '/admin/reservations/{id}/timeline',
            requirements: ['id' => '\d+'],
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminReservationTimelineProvider::class,
            openapi: new OpenApiOperation(
                summary: 'Chronology of a reservation in scope',
                description: 'Entries oldest first. source: reservation (created, cancelled, completed), audit (cancelled, refunded, closed, overtime_charge_retried, overtime_reminder_sent, locker_reassigned, extended, incident_*: with actorType, actorEmail and reason), locker (opening attempts) or incident.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminReservationTimelineResource
{
    /**
     * @param list<AdminTimelineEntry> $entries
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly int $id,
        public readonly array $entries,
    ) {
    }
}
