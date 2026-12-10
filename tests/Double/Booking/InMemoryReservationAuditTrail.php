<?php

namespace App\Tests\Double\Booking;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Entity\ReservationAuditEntry;
use App\Booking\Domain\Repository\ReservationAuditTrailInterface;

final class InMemoryReservationAuditTrail implements ReservationAuditTrailInterface
{
    /** @var list<ReservationAuditEntry> */
    public array $entries = [];

    public function add(ReservationAuditEntry $entry): void
    {
        $this->entries[] = $entry;
    }

    public function findByReservation(Reservation $reservation): array
    {
        return array_values(array_filter($this->entries, static fn (ReservationAuditEntry $e) => $e->getReservation() === $reservation));
    }

    /**
     * @return list<string>
     */
    public function actions(): array
    {
        return array_map(static fn (ReservationAuditEntry $e) => $e->getAction()->value, $this->entries);
    }

    public function last(): ReservationAuditEntry
    {
        return $this->entries[\count($this->entries) - 1] ?? throw new \LogicException('No audit entry.');
    }
}
