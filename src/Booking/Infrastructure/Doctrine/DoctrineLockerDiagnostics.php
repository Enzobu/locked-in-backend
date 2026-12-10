<?php

namespace App\Booking\Infrastructure\Doctrine;

use App\Device\Domain\Enum\LockerActionType;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Repository\LockerDiagnostics;
use App\Booking\Domain\Repository\LockerDiagnosticsInterface;
use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Entity\LockerEvent;
use App\Device\Domain\Enum\LockerActionStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Reads the Device entities (#72) to describe the locker of a reservation
 * (#99): only their Domain is used (rule 3).
 */
final class DoctrineLockerDiagnostics implements LockerDiagnosticsInterface
{
    private const RECENT_EVENTS = 10;
    private const RECENT_EVENTS_HOURS = 24;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function diagnose(Reservation $reservation, \DateTimeImmutable $now): LockerDiagnostics
    {
        $locker = $reservation->getLocker() ?? throw new \LogicException('A reservation always has a locker.');
        $device = $locker->getDevice();

        /** @var list<LockerAction> $attempts */
        $attempts = $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(LockerAction::class, 'a')
            ->andWhere('a.reservation = :reservation')
            ->andWhere('a.locker = :locker')
            ->andWhere('a.type = :open')
            ->andWhere('a.status != :refused')
            ->setParameter('reservation', $reservation)
            ->setParameter('locker', $locker)
            ->setParameter('open', LockerActionType::OPEN)
            ->setParameter('refused', LockerActionStatus::REFUSED->value)
            ->orderBy('a.requestedAt', 'DESC')
            ->addOrderBy('a.id', 'DESC')
            ->getQuery()
            ->getResult();

        /** @var list<LockerEvent> $events */
        $events = $this->entityManager->createQueryBuilder()
            ->select('e')
            ->from(LockerEvent::class, 'e')
            ->andWhere('e.locker = :locker')
            ->andWhere('e.occurredAt >= :since')
            ->setParameter('locker', $locker)
            ->setParameter('since', $now->modify(sprintf('-%d hours', self::RECENT_EVENTS_HOURS)))
            ->orderBy('e.occurredAt', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->setMaxResults(self::RECENT_EVENTS)
            ->getQuery()
            ->getResult();

        $last = $attempts[0] ?? null;

        return new LockerDiagnostics(
            lockerStatus: $locker->getStatus(),
            deviceIdentifier: $device?->getIdentifier(),
            deviceLastSeenAt: $device?->getLastSeenAt(),
            lastOpeningAttempt: $last !== null ? [
                'status' => $last->getStatus()->value,
                'requestedAt' => $last->getRequestedAt()->format(\DateTimeInterface::ATOM),
                'error' => $last->getErrorMessage(),
            ] : null,
            failedOpeningAttempts: count(array_filter($attempts, static fn (LockerAction $a) => $a->getStatus() === LockerActionStatus::FAILED)),
            successfulOpenings: count(array_filter($attempts, static fn (LockerAction $a) => $a->getStatus() === LockerActionStatus::SUCCESS)),
            recentEvents: array_map(static fn (LockerEvent $e) => [
                'type' => (string) $e->getType()?->value,
                'occurredAt' => $e->getOccurredAt()->format(\DateTimeInterface::ATOM),
            ], $events),
        );
    }
}
