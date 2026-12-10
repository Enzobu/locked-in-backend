<?php

namespace App\Booking\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Booking\Application\ApplyIncidentFallback\ApplyIncidentFallback;
use App\Booking\Infrastructure\Api\BookingHttpErrors;
use App\Booking\Infrastructure\Api\CurrentCustomer;
use App\Booking\Infrastructure\Api\Dto\IncidentFallbackInput;
use App\Booking\Infrastructure\Api\Resource\IncidentResource;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * POST /api/incidents/{id}/fallback (#99).
 *
 * @implements ProcessorInterface<IncidentFallbackInput, IncidentResource>
 */
final class ApplyIncidentFallbackProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ApplyIncidentFallback $applyFallback,
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    /**
     * @param IncidentFallbackInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): IncidentResource
    {
        $customer = $this->currentCustomer->get();
        $id = PaginatedCollection::id($uriVariables) ?? throw new NotFoundHttpException('Not Found');

        $incident = BookingHttpErrors::call(fn () => ($this->applyFallback)($data->toCommand($id, $customer)));

        return IncidentResource::fromEntity($incident, false);
    }
}
