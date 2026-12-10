<?php

namespace App\Booking\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Enum\IncidentResolution;
use App\Booking\Domain\Enum\IncidentStatus;
use App\Booking\Domain\Enum\IncidentType;
use App\Booking\Infrastructure\Api\Dto\IncidentFallbackInput;
use App\Booking\Infrastructure\Api\Dto\ReportIncidentInput;
use App\Booking\Infrastructure\Api\Processor\ApplyIncidentFallbackProcessor;
use App\Booking\Infrastructure\Api\Processor\ReportIncidentProcessor;
use App\Booking\Infrastructure\Api\Provider\IncidentProvider;

/**
 * A problem the customer reported on one of their reservations (#99).
 */
#[ApiResource(
    shortName: 'Incident',
    operations: [
        new Post(
            uriTemplate: '/reservations/{id}/incidents',
            requirements: ['id' => '\d+'],
            name: 'api_reservations_incidents_report',
            security: "is_granted('ROLE_CUSTOMER')",
            input: ReportIncidentInput::class,
            read: false,
            processor: ReportIncidentProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(
                summary: 'Report an incident on a reservation',
                description: 'type: locker_wont_open, door_wont_close, locker_damaged or other; description is optional (2000 characters at most). Allowed on a paid reservation upcoming or in progress, or ended less than 24 hours ago (409 otherwise). 201 with the incident; 200 with the existing one when the same problem is already reported and not resolved. The support is alerted. When fallbackAvailable is true, the customer can solve it at once with POST /api/incidents/{id}/fallback; trying again is POST /api/reservations/{id}/open.',
            ),
        ),
        new GetCollection(
            uriTemplate: '/incidents',
            security: "is_granted('ROLE_CUSTOMER')",
            provider: IncidentProvider::class,
            openapi: new OpenApiOperation(
                summary: "The customer's incidents, latest first",
                parameters: [
                    new Parameter(name: 'reservationId', in: 'query', description: 'Only the incidents of this reservation.', required: false, schema: ['type' => 'integer']),
                ],
            ),
        ),
        new Get(
            uriTemplate: '/incidents/{id}',
            requirements: ['id' => '\d+'],
            security: "is_granted('ROLE_CUSTOMER')",
            provider: IncidentProvider::class,
            openapi: new OpenApiOperation(summary: 'One of the customer\'s incidents'),
        ),
        new Post(
            uriTemplate: '/incidents/{id}/fallback',
            requirements: ['id' => '\d+'],
            name: 'api_incidents_fallback',
            status: 200,
            security: "is_granted('ROLE_CUSTOMER')",
            input: IncidentFallbackInput::class,
            read: false,
            processor: ApplyIncidentFallbackProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(
                summary: 'Solve a locker that does not open, without waiting for the support',
                description: 'action: reassign (the reservation moves to another free locker of the same bay and size, same window and price) or refund (the reservation is cancelled and fully refunded). Only for a locker_wont_open incident on a paid reservation never opened, during its opening window, when the platform confirms the failure (locker offline or out of order, or last opening attempt failed): 409 otherwise, with the reason. The incident is then resolved.',
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class IncidentResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id,
        public readonly ?int $reservationId,
        public readonly ?string $reservationCode,
        // Locker concerned (the reservation may since have moved to another one).
        public readonly ?int $lockerNumber,
        public readonly IncidentType $type,
        public readonly IncidentStatus $status,
        public readonly ?string $description,
        public readonly ?IncidentResolution $resolution,
        public readonly ?string $resolutionNote,
        // True when the customer can solve it now with /fallback.
        public readonly bool $fallbackAvailable,
        public readonly \DateTimeImmutable $createdAt,
        public readonly ?\DateTimeImmutable $resolvedAt,
    ) {
    }

    public static function fromEntity(Incident $incident, bool $fallbackAvailable): self
    {
        $reservation = $incident->getReservation();

        return new self(
            id: $incident->getId(),
            reservationId: $reservation->getId(),
            reservationCode: $reservation->getPublicCode(),
            lockerNumber: $incident->getLocker()->getNumber(),
            type: $incident->getType(),
            status: $incident->getStatus(),
            description: $incident->getDescription(),
            resolution: $incident->getResolution(),
            resolutionNote: $incident->getResolutionNote(),
            fallbackAvailable: $fallbackAvailable,
            createdAt: $incident->getCreatedAt(),
            resolvedAt: $incident->getResolvedAt(),
        );
    }
}
