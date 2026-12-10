<?php

namespace App\Tests\Double\Booking;

use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\IncidentType;
use App\Booking\Domain\Repository\IncidentRepositoryInterface;

final class InMemoryIncidentRepository implements IncidentRepositoryInterface
{
    /** @var array<int, Incident> */
    public array $incidents = [];

    private int $nextId = 1;

    public function findById(int $id): ?Incident
    {
        return $this->incidents[$id] ?? null;
    }

    public function findUnresolved(Reservation $reservation, ?IncidentType $type = null): ?Incident
    {
        foreach ($this->incidents as $incident) {
            if ($incident->getReservation() === $reservation && !$incident->isResolved() && ($type === null || $incident->getType() === $type)) {
                return $incident;
            }
        }

        return null;
    }

    public function findByReservation(Reservation $reservation): array
    {
        return array_values(array_filter($this->incidents, static fn (Incident $i) => $i->getReservation() === $reservation));
    }

    public function save(Incident $incident): void
    {
        if ($incident->getId() === null) {
            (new \ReflectionProperty(Incident::class, 'id'))->setValue($incident, $this->nextId++);
        }
        $this->incidents[(int) $incident->getId()] = $incident;
    }
}
