<?php

namespace App\Booking\Infrastructure\Api\Provider\Admin;

use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Infrastructure\Doctrine\Repository\IncidentRepository;
use App\Booking\Infrastructure\Doctrine\Repository\ReservationRepository;
use App\Identity\Application\AdminScope;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Loads the reservation or incident of an admin route inside the user's
 * scope (#61): out of scope is not found (404).
 */
final class ScopedBooking
{
    public function __construct(
        private readonly ReservationRepository $reservations,
        private readonly IncidentRepository $incidents,
        private readonly AdminScope $scope,
    ) {
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    public function reservation(array $uriVariables): Reservation
    {
        $id = PaginatedCollection::id($uriVariables);

        return ($id !== null ? $this->reservations->findOneForAdmin($id, $this->scope->company()) : null)
            ?? throw new NotFoundHttpException('Reservation not found.');
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    public function incident(array $uriVariables): Incident
    {
        $id = PaginatedCollection::id($uriVariables);

        return ($id !== null ? $this->incidents->findOneForAdmin($id, $this->scope->company()) : null)
            ?? throw new NotFoundHttpException('Incident not found.');
    }
}
