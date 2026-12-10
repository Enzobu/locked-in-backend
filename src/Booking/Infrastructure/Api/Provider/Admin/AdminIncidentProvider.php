<?php

namespace App\Booking\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Enum\IncidentStatus;
use App\Booking\Domain\Enum\IncidentType;
use App\Booking\Infrastructure\Api\Resource\Admin\AdminIncidentResource;
use App\Booking\Infrastructure\Doctrine\Repository\IncidentRepository;
use App\Identity\Application\AdminScope;
use App\Shared\Infrastructure\Api\PaginatedCollection;

/**
 * Incidents on the lockers inside the user's scope (#99, #61).
 *
 * @implements ProviderInterface<AdminIncidentResource>
 */
final class AdminIncidentProvider implements ProviderInterface
{
    public function __construct(
        private readonly IncidentRepository $incidents,
        private readonly AdminScope $scope,
        private readonly PaginatedCollection $paginatedCollection,
    ) {
    }

    /**
     * @return AdminIncidentResource|iterable<AdminIncidentResource>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $company = $this->scope->company();

        if ($operation instanceof CollectionOperationInterface) {
            $filters = [
                'status' => IncidentStatus::tryFrom((string) PaginatedCollection::stringFilter($context, 'status')),
                'type' => IncidentType::tryFrom((string) PaginatedCollection::stringFilter($context, 'type')),
                'companyId' => PaginatedCollection::intFilter($context, 'companyId'),
                'lockerBayId' => PaginatedCollection::intFilter($context, 'lockerBayId'),
                'lockerId' => PaginatedCollection::intFilter($context, 'lockerId'),
                'reservationId' => PaginatedCollection::intFilter($context, 'reservationId'),
            ];

            return $this->paginatedCollection->provide(
                $operation,
                $context,
                fn (int $offset, ?int $limit) => $this->incidents->paginateForAdmin($company, $filters, $offset, $limit),
                static fn (Incident $incident) => AdminIncidentResource::fromEntity($incident),
            );
        }

        $id = PaginatedCollection::id($uriVariables);
        $incident = $id !== null ? $this->incidents->findOneForAdmin($id, $company) : null;

        return $incident !== null ? AdminIncidentResource::fromEntity($incident) : null;
    }
}
