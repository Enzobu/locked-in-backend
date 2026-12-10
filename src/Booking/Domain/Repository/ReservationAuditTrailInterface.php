<?php

namespace App\Booking\Domain\Repository;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Entity\ReservationAuditEntry;

/**
 * Audit trail of the reservations (#88), append only.
 */
interface ReservationAuditTrailInterface
{
    /**
     * Persists the entry and flushes the unit of work.
     */
    public function add(ReservationAuditEntry $entry): void;

    /**
     * Entries of the reservation, oldest first.
     *
     * @return list<ReservationAuditEntry>
     */
    public function findByReservation(Reservation $reservation): array;
}
