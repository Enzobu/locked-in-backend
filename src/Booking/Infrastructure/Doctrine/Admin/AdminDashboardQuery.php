<?php

namespace App\Booking\Infrastructure\Doctrine\Admin;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Entity\LockerEvent;
use App\Identity\Domain\Entity\Customer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Read model of the back-office dashboard. Every figure is restricted to the
 * lockers of $scope when it is set (operators, #61); null means the whole
 * platform (platform admins).
 *
 * It reads entities of several modules through their Domain classes only.
 */
final class AdminDashboardQuery
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @return array<string, int> number of lockers per LockerStatus value
     */
    public function lockerCountsByStatus(?Company $scope): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('l.status AS status, COUNT(l.id) AS total')
            ->from(Locker::class, 'l')
            ->innerJoin('l.lockerBay', 'b')
            ->groupBy('l.status');
        self::scope($qb, $scope);

        $counts = array_fill_keys(array_map(static fn (LockerStatus $s) => $s->value, LockerStatus::cases()), 0);
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $status = $row['status'] instanceof LockerStatus ? $row['status']->value : (string) $row['status'];
            $counts[$status] = (int) $row['total'];
        }

        return $counts;
    }

    public function lockerBayCount(?Company $scope): int
    {
        $qb = $this->em->createQueryBuilder()->select('COUNT(b.id)')->from(LockerBay::class, 'b');
        self::scope($qb, $scope);

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Active (not deactivated) customers; for an operator, those who booked one of its lockers.
     */
    public function customerCount(?Company $scope): int
    {
        $qb = $this->em->createQueryBuilder()
            ->select('COUNT(c.id)')
            ->from(Customer::class, 'c')
            ->andWhere('c.isDeleted = false');

        if ($scope !== null) {
            $qb->andWhere(sprintf(
                'EXISTS (SELECT r.id FROM %s r JOIN r.locker rl JOIN rl.lockerBay rb WHERE r.customer = c AND rb.company = :scope)',
                Reservation::class,
            ))->setParameter('scope', $scope);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @return array<string, int> number of reservations per ReservationStatus value
     */
    public function reservationCountsByStatus(?Company $scope): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('r.status AS status, COUNT(r.id) AS total')
            ->from(Reservation::class, 'r')
            ->innerJoin('r.locker', 'l')
            ->innerJoin('l.lockerBay', 'b')
            ->groupBy('r.status');
        self::scope($qb, $scope);

        $counts = array_fill_keys(array_map(static fn (ReservationStatus $s) => $s->value, ReservationStatus::cases()), 0);
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $status = $row['status'] instanceof ReservationStatus ? $row['status']->value : (string) $row['status'];
            $counts[$status] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * Next confirmed or active reservations starting from now.
     *
     * @return list<Reservation>
     */
    public function upcomingReservations(?Company $scope, \DateTimeImmutable $now, int $limit): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('r', 'c', 'l', 'b')
            ->from(Reservation::class, 'r')
            ->leftJoin('r.customer', 'c')
            ->innerJoin('r.locker', 'l')
            ->innerJoin('l.lockerBay', 'b')
            ->andWhere('r.startsAt >= :now')
            ->andWhere('r.status IN (:statuses)')
            ->setParameter('now', $now)
            ->setParameter('statuses', [ReservationStatus::CONFIRMED->value, ReservationStatus::ACTIVE->value])
            ->orderBy('r.startsAt', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->setMaxResults($limit);
        self::scope($qb, $scope);

        return $qb->getQuery()->getResult();
    }

    /**
     * Offline or out-of-order lockers, most recently updated first.
     *
     * @return list<Locker>
     */
    public function lockerAlerts(?Company $scope, int $limit): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('l', 'b')
            ->from(Locker::class, 'l')
            ->innerJoin('l.lockerBay', 'b')
            ->andWhere('l.status IN (:statuses)')
            ->setParameter('statuses', [LockerStatus::OFFLINE->value, LockerStatus::OUT_OF_ORDER->value])
            ->orderBy('l.updatedAt', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->setMaxResults($limit);
        self::scope($qb, $scope);

        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<LockerAction>
     */
    public function recentActions(?Company $scope, int $limit): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('a', 'l', 'b')
            ->from(LockerAction::class, 'a')
            ->innerJoin('a.locker', 'l')
            ->innerJoin('l.lockerBay', 'b')
            ->orderBy('a.requestedAt', 'DESC')
            ->addOrderBy('a.id', 'DESC')
            ->setMaxResults($limit);
        self::scope($qb, $scope);

        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<LockerEvent>
     */
    public function recentEvents(?Company $scope, int $limit): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('e', 'l', 'b')
            ->from(LockerEvent::class, 'e')
            ->innerJoin('e.locker', 'l')
            ->innerJoin('l.lockerBay', 'b')
            ->orderBy('e.occurredAt', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->setMaxResults($limit);
        self::scope($qb, $scope);

        return $qb->getQuery()->getResult();
    }

    /**
     * Every query joins the locker bay as "b".
     */
    private static function scope(QueryBuilder $qb, ?Company $scope): void
    {
        if ($scope !== null) {
            $qb->andWhere('b.company = :scope')->setParameter('scope', $scope);
        }
    }
}
