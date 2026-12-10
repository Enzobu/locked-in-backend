<?php

namespace App\Booking\Infrastructure\Api\Provider;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Booking\Application\Incident\IncidentFallbackPolicy;
use App\Booking\Domain\Entity\Incident;
use App\Booking\Infrastructure\Api\CurrentCustomer;
use App\Booking\Infrastructure\Api\Resource\IncidentResource;
use App\Booking\Infrastructure\Doctrine\Repository\IncidentRepository;
use App\Shared\Infrastructure\Api\PaginatedCollection;

/**
 * The incidents of the authenticated customer (#99): another customer's
 * incident is not found (404).
 *
 * @implements ProviderInterface<IncidentResource>
 */
final class IncidentProvider implements ProviderInterface
{
    public function __construct(
        private readonly IncidentRepository $incidents,
        private readonly CurrentCustomer $currentCustomer,
        private readonly PaginatedCollection $paginatedCollection,
        private readonly IncidentFallbackPolicy $fallbackPolicy,
    ) {
    }

    /**
     * @return IncidentResource|iterable<IncidentResource>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $customer = $this->currentCustomer->get();
        $now = new \DateTimeImmutable();
        $map = fn (Incident $incident) => IncidentResource::fromEntity($incident, $this->fallbackPolicy->isAvailable($incident, $now));

        if ($operation instanceof CollectionOperationInterface) {
            $reservationId = PaginatedCollection::intFilter($context, 'reservationId');

            return $this->paginatedCollection->provide(
                $operation,
                $context,
                fn (int $offset, ?int $limit) => $this->incidents->paginateOwnedBy($customer, $reservationId, $offset, $limit),
                $map,
            );
        }

        $id = PaginatedCollection::id($uriVariables);
        $incident = $id !== null ? $this->incidents->findOneOwnedBy($id, $customer) : null;

        return $incident !== null ? $map($incident) : null;
    }
}
