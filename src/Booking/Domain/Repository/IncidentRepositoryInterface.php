<?php

namespace App\Booking\Domain\Repository;

use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\IncidentType;

/**
 * Persistence of the incidents (#99).
 */
interface IncidentRepositoryInterface
{
    public function findById(int $id): ?Incident;

    /**
     * The incident of this type still open or acknowledged on the reservation.
     */
    public function findUnresolved(Reservation $reservation, ?IncidentType $type = null): ?Incident;

    /**
     * Incidents of the reservation, oldest first.
     *
     * @return list<Incident>
     */
    public function findByReservation(Reservation $reservation): array;

    /**
     * Persists the incident and flushes the unit of work.
     */
    public function save(Incident $incident): void;
}
