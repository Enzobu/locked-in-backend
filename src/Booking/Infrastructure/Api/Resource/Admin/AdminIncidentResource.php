<?php

namespace App\Booking\Infrastructure\Api\Resource\Admin;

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
use App\Booking\Infrastructure\Api\Dto\Admin\AdminCompanySummary;
use App\Booking\Infrastructure\Api\Dto\Admin\AdminCustomerReference;
use App\Booking\Infrastructure\Api\Dto\Admin\AdminIncidentReservationReference;
use App\Booking\Infrastructure\Api\Dto\Admin\AdminIncidentUserReference;
use App\Booking\Infrastructure\Api\Dto\Admin\AdminLockerReference;
use App\Booking\Infrastructure\Api\Dto\Admin\ResolveIncidentInput;
use App\Booking\Infrastructure\Api\Processor\Admin\AcknowledgeIncidentProcessor;
use App\Booking\Infrastructure\Api\Processor\Admin\ResolveIncidentProcessor;
use App\Booking\Infrastructure\Api\Provider\Admin\AdminIncidentProvider;

/**
 * Incident reported by a customer (#99), as handled by the back office, in
 * the user's scope (#61): list, detail with the locker diagnostics,
 * acknowledgement and resolution.
 */
#[ApiResource(
    shortName: 'AdminIncident',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/incidents',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminIncidentProvider::class,
            openapi: new OpenApiOperation(
                summary: 'List the incidents in scope',
                description: 'Unresolved first, then latest first.',
                parameters: [
                    new Parameter(name: 'status', in: 'query', description: 'open, acknowledged or resolved.', required: false, schema: ['type' => 'string', 'enum' => ['open', 'acknowledged', 'resolved']]),
                    new Parameter(name: 'type', in: 'query', required: false, schema: ['type' => 'string', 'enum' => ['locker_wont_open', 'door_wont_close', 'locker_damaged', 'other']]),
                    new Parameter(name: 'companyId', in: 'query', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'lockerBayId', in: 'query', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'lockerId', in: 'query', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'reservationId', in: 'query', required: false, schema: ['type' => 'integer']),
                ],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Get(
            uriTemplate: '/admin/incidents/{id}',
            requirements: ['id' => '\d+'],
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminIncidentProvider::class,
            openapi: new OpenApiOperation(summary: 'Get an incident in scope', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Post(
            uriTemplate: '/admin/incidents/{id}/acknowledge',
            requirements: ['id' => '\d+'],
            name: 'api_admin_incidents_acknowledge',
            status: 200,
            security: "is_granted('ROLE_OPERATOR')",
            input: false,
            read: false,
            deserialize: false,
            processor: AcknowledgeIncidentProcessor::class,
            openapi: new OpenApiOperation(summary: 'Take an incident in charge', description: 'Idempotent. 409 once resolved. No body.', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Post(
            uriTemplate: '/admin/incidents/{id}/resolve',
            requirements: ['id' => '\d+'],
            name: 'api_admin_incidents_resolve',
            status: 200,
            security: "is_granted('ROLE_OPERATOR')",
            input: ResolveIncidentInput::class,
            read: false,
            processor: ResolveIncidentProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(
                summary: 'Resolve an incident, applying its remedy',
                description: 'resolution: refunded (refundAmountCents, absent for everything left; a reservation not started yet is also cancelled), reassigned (lockerId of the same company, absent to pick a free locker of the same bay and size; the reservation must be CONFIRMED), extended (extensionMinutes, free), remote_opened (the door was opened with the admin locker opening of #89, recorded only) or no_action (note required). The incident is resolved only when the remedy succeeded (409, 422, 502 or 503 otherwise). The customer receives an email and a push notification.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminIncidentResource
{
    /**
     * @param array<string, mixed> $diagnostics
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id,
        public readonly IncidentType $type,
        public readonly IncidentStatus $status,
        public readonly ?string $description,
        public readonly AdminIncidentReservationReference $reservation,
        public readonly ?AdminCustomerReference $customer,
        // Locker concerned when it was reported.
        public readonly AdminLockerReference $locker,
        public readonly ?AdminCompanySummary $company,
        // Snapshot when it was reported: locker status, board, opening attempts, door events, failureConfirmed.
        public readonly array $diagnostics,
        public readonly ?AdminIncidentUserReference $acknowledgedBy,
        public readonly ?\DateTimeImmutable $acknowledgedAt,
        public readonly ?IncidentResolution $resolution,
        public readonly ?string $resolutionNote,
        // Null for a resolution chosen by the customer.
        public readonly ?AdminIncidentUserReference $resolvedBy,
        public readonly ?\DateTimeImmutable $resolvedAt,
        public readonly \DateTimeImmutable $createdAt,
        public readonly \DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromEntity(Incident $incident): self
    {
        $reservation = $incident->getReservation();
        $customer = $reservation->getCustomer();
        $company = $incident->getLocker()->getLockerBay()?->getCompany();

        return new self(
            id: $incident->getId(),
            type: $incident->getType(),
            status: $incident->getStatus(),
            description: $incident->getDescription(),
            reservation: AdminIncidentReservationReference::fromEntity($reservation),
            customer: $customer !== null ? AdminCustomerReference::fromEntity($customer) : null,
            locker: AdminLockerReference::fromEntity($incident->getLocker()),
            company: $company !== null ? AdminCompanySummary::fromEntity($company) : null,
            diagnostics: $incident->getDiagnostics(),
            acknowledgedBy: AdminIncidentUserReference::fromEntity($incident->getAcknowledgedBy()),
            acknowledgedAt: $incident->getAcknowledgedAt(),
            resolution: $incident->getResolution(),
            resolutionNote: $incident->getResolutionNote(),
            resolvedBy: AdminIncidentUserReference::fromEntity($incident->getResolvedBy()),
            resolvedAt: $incident->getResolvedAt(),
            createdAt: $incident->getCreatedAt(),
            updatedAt: $incident->getUpdatedAt(),
        );
    }
}
