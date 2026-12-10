<?php

namespace App\Booking\Infrastructure\Doctrine\Repository;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Entity\ReservationAuditEntry;
use App\Booking\Domain\Repository\ReservationAuditTrailInterface;
use Doctrine\ORM\EntityManagerInterface;

final class ReservationAuditTrail implements ReservationAuditTrailInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function add(ReservationAuditEntry $entry): void
    {
        $this->entityManager->persist($entry);
        $this->entityManager->flush();
    }

    public function findByReservation(Reservation $reservation): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('e', 'u', 'c')
            ->from(ReservationAuditEntry::class, 'e')
            ->leftJoin('e.actorUser', 'u')
            ->leftJoin('e.actorCustomer', 'c')
            ->andWhere('e.reservation = :reservation')
            ->setParameter('reservation', $reservation)
            ->orderBy('e.occurredAt', 'ASC')
            ->addOrderBy('e.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
