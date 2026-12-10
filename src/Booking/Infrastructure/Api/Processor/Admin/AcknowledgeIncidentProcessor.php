<?php

namespace App\Booking\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Booking\Application\AcknowledgeIncident\AcknowledgeIncident;
use App\Booking\Infrastructure\Api\BookingHttpErrors;
use App\Booking\Infrastructure\Api\Provider\Admin\ScopedBooking;
use App\Booking\Infrastructure\Api\Resource\Admin\AdminIncidentResource;
use App\Identity\Application\AdminScope;

/**
 * POST /api/admin/incidents/{id}/acknowledge (#99). No body.
 *
 * @implements ProcessorInterface<null, AdminIncidentResource>
 */
final class AcknowledgeIncidentProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ScopedBooking $scoped,
        private readonly AdminScope $scope,
        private readonly AcknowledgeIncident $acknowledgeIncident,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminIncidentResource
    {
        $incident = $this->scoped->incident($uriVariables);
        $incident = BookingHttpErrors::call(fn () => ($this->acknowledgeIncident)($incident, $this->scope->user()));

        return AdminIncidentResource::fromEntity($incident);
    }
}
