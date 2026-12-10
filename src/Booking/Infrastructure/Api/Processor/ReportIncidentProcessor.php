<?php

namespace App\Booking\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Booking\Application\Incident\IncidentFallbackPolicy;
use App\Booking\Application\ReportIncident\ReportIncident;
use App\Booking\Infrastructure\Api\BookingHttpErrors;
use App\Booking\Infrastructure\Api\CurrentCustomer;
use App\Booking\Infrastructure\Api\Dto\ReportIncidentInput;
use App\Booking\Infrastructure\Api\Resource\IncidentResource;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use App\Shared\Infrastructure\Api\ResponseStatus;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * POST /api/reservations/{id}/incidents (#99): 201, or 200 with the incident
 * already reported.
 *
 * @implements ProcessorInterface<ReportIncidentInput, IncidentResource>
 */
final class ReportIncidentProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ReportIncident $reportIncident,
        private readonly CurrentCustomer $currentCustomer,
        private readonly IncidentFallbackPolicy $fallbackPolicy,
    ) {
    }

    /**
     * @param ReportIncidentInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): IncidentResource
    {
        $customer = $this->currentCustomer->get();
        $id = PaginatedCollection::id($uriVariables) ?? throw new NotFoundHttpException('Not Found');

        $result = BookingHttpErrors::call(fn () => ($this->reportIncident)($data->toCommand($id, $customer)));

        $request = $context['request'] ?? null;
        if (!$result->created && $request instanceof Request) {
            ResponseStatus::override($request, Response::HTTP_OK);
        }

        return IncidentResource::fromEntity($result->incident, $this->fallbackPolicy->isAvailable($result->incident, new \DateTimeImmutable()));
    }
}
