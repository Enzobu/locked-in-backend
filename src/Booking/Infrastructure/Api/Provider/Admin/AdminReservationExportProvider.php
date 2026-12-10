<?php

namespace App\Booking\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Infrastructure\Api\Resource\Admin\AdminReservationExportResource;
use App\Booking\Infrastructure\Doctrine\Admin\AdminReservationFilters;
use App\Booking\Infrastructure\Doctrine\Repository\ReservationRepository;
use App\Identity\Application\AdminScope;
use Symfony\Component\Clock\ClockInterface;

/**
 * CSV export of the reservation search (#88), in the user's scope.
 *
 * @implements ProviderInterface<AdminReservationExportResource>
 */
final class AdminReservationExportProvider implements ProviderInterface
{
    public function __construct(
        private readonly ReservationRepository $reservations,
        private readonly AdminScope $scope,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return list<AdminReservationExportResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $rows = $this->reservations->searchForAdmin(
            $this->scope->company(),
            AdminReservationFilters::fromContext($context),
            $this->clock->now(),
            AdminReservationExportResource::MAX_ROWS,
        );

        return array_map(static fn (Reservation $reservation) => AdminReservationExportResource::fromEntity($reservation), $rows);
    }
}
