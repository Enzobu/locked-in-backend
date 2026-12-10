<?php

namespace App\Booking\Infrastructure\Doctrine\Admin;

use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Repository\ReservationAuditTrailInterface;
use App\Booking\Infrastructure\Api\Dto\Admin\AdminTimelineEntry;
use App\Device\Domain\Entity\LockerAction;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Chronology of a reservation for the back office (#88): its lifecycle
 * dates, the audit trail (who did what), the locker opening attempts (#58,
 * read from the Device entities) and the incidents (#99), oldest first.
 */
final class AdminReservationTimelineQuery
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReservationAuditTrailInterface $auditTrail,
    ) {
    }

    /**
     * @return list<AdminTimelineEntry>
     */
    public function entries(Reservation $reservation): array
    {
        $entries = [];
        if ($reservation->getCreatedAt() !== null) {
            $entries[] = new AdminTimelineEntry($reservation->getCreatedAt(), 'reservation', 'created', 'customer', $reservation->getCustomer()?->getEmail(), null, [
                'startsAt' => $reservation->getStartsAt()?->format(\DateTimeInterface::ATOM),
                'endsAt' => $reservation->getEndsAt()?->format(\DateTimeInterface::ATOM),
                'plannedAmountCents' => $reservation->getPlannedAmountCents(),
            ]);
        }
        if ($reservation->getCancelledAt() !== null) {
            $entries[] = new AdminTimelineEntry($reservation->getCancelledAt(), 'reservation', 'cancelled', details: ['refundStatus' => $reservation->getRefundStatus()->value]);
        }
        if ($reservation->getActualEndsAt() !== null) {
            $entries[] = new AdminTimelineEntry($reservation->getActualEndsAt(), 'reservation', 'completed', details: [
                'overtimeMinutes' => $reservation->getOvertimeMinutes(),
                'overtimeAmountCents' => $reservation->getOvertimeAmountCents(),
                'overtimePaymentStatus' => $reservation->getOvertimePaymentStatus()->value,
            ]);
        }

        foreach ($this->auditTrail->findByReservation($reservation) as $entry) {
            $entries[] = new AdminTimelineEntry($entry->getOccurredAt(), 'audit', $entry->getAction()->value, $entry->getActorType()->value, $entry->getActorEmail(), $entry->getReason(), $entry->getDetails());
        }

        /** @var list<LockerAction> $actions */
        $actions = $this->entityManager->createQueryBuilder()
            ->select('a', 'l', 'u', 'c')
            ->from(LockerAction::class, 'a')
            ->innerJoin('a.locker', 'l')
            ->leftJoin('a.requestedByUser', 'u')
            ->leftJoin('a.requestedByCustomer', 'c')
            ->andWhere('a.reservation = :reservation')
            ->setParameter('reservation', $reservation)
            ->getQuery()
            ->getResult();
        foreach ($actions as $action) {
            $user = $action->getRequestedByUser();
            $customer = $action->getRequestedByCustomer();
            $entries[] = new AdminTimelineEntry(
                $action->getRequestedAt() ?? new \DateTimeImmutable('@0'),
                'locker',
                (string) $action->getType(),
                $user !== null ? 'back_office' : ($customer !== null ? 'customer' : null),
                $user?->getEmail() ?? $customer?->getEmail(),
                null,
                [
                    'status' => $action->getStatus()->value,
                    'lockerId' => $action->getLocker()?->getId(),
                    'lockerNumber' => $action->getLocker()?->getNumber(),
                    'error' => $action->getErrorMessage(),
                ],
            );
        }

        /** @var list<Incident> $incidents */
        $incidents = $this->entityManager->getRepository(Incident::class)->findBy(['reservation' => $reservation]);
        foreach ($incidents as $incident) {
            $entries[] = new AdminTimelineEntry($incident->getCreatedAt(), 'incident', 'reported', 'customer', $reservation->getCustomer()?->getEmail(), $incident->getDescription(), [
                'incidentId' => $incident->getId(),
                'type' => $incident->getType()->value,
                'status' => $incident->getStatus()->value,
                'resolution' => $incident->getResolution()?->value,
            ]);
        }

        usort($entries, static fn (AdminTimelineEntry $a, AdminTimelineEntry $b) => $a->at <=> $b->at);

        return $entries;
    }
}
