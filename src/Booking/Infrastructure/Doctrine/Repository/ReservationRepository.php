<?php

namespace App\Booking\Infrastructure\Doctrine\Repository;

use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\IncidentStatus;
use App\Booking\Domain\Enum\ReservationReminder;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Repository\HeldSlotsInterface;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Booking\Infrastructure\Doctrine\Admin\AdminReservationFilters;
use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Enum\DisputeStatus;
use App\Payment\Domain\Enum\PaymentStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Reservation>
 */
class ReservationRepository extends ServiceEntityRepository implements ReservationRepositoryInterface, HeldSlotsInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    public function findById(int $id): ?Reservation
    {
        return $this->find($id);
    }

    public function findOneByPaymentId(string $paymentId): ?Reservation
    {
        return $this->findOneBy(['paymentIntentId' => $paymentId])
            ?? $this->findOneBy(['overtimePaymentIntentId' => $paymentId]);
    }

    public function findByCustomer(Customer $customer): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.customer = :customer')
            ->setParameter('customer', $customer)
            ->orderBy('r.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function save(Reservation $reservation): void
    {
        $this->getEntityManager()->persist($reservation);
        $this->getEntityManager()->flush();
    }

    /**
     * The customer's reservation with this id, null when it does not exist or
     * belongs to someone else. The embedded locker is loaded in the same query.
     */
    public function findOneOwnedBy(int $id, Customer $customer): ?Reservation
    {
        return $this->ownedWithLocker($customer)
            ->andWhere('r.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * One page of the customer's reservations, most recent first (startsAt,
     * then id, descending). The locker, its specification, bay, company and
     * address are fetched in the same query: a page costs two queries (count
     * and page), whatever its size.
     *
     * @return Paginator<Reservation>
     */
    public function paginateOwnedBy(Customer $customer, int $offset, int $limit): Paginator
    {
        $query = $this->ownedWithLocker($customer)
            ->orderBy('r.startsAt', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery();

        return new Paginator($query, fetchJoinCollection: false);
    }

    /**
     * Reservations of the customer, with every relation embedded by the API
     * (all to-one, so the joins never multiply rows).
     */
    private function ownedWithLocker(Customer $customer): QueryBuilder
    {
        return $this->createQueryBuilder('r')
            ->innerJoin('r.locker', 'l')->addSelect('l')
            ->leftJoin('l.specification', 's')->addSelect('s')
            ->leftJoin('l.lockerBay', 'b')->addSelect('b')
            ->leftJoin('b.company', 'c')->addSelect('c')
            ->leftJoin('c.address', 'a')->addSelect('a')
            ->andWhere('r.customer = :customer')
            ->setParameter('customer', $customer);
    }

    /**
     * Two windows overlap when existing.startsAt < new.endsAt AND existing.endsAt > new.startsAt.
     *
     * @return list<Reservation>
     */
    public function findOverlapping(
        Locker $locker,
        \DateTimeImmutable $startsAt,
        \DateTimeImmutable $endsAt,
        ?int $excludeReservationId = null,
    ): array {
        $qb = $this->holdingSlotOverlapping($startsAt, $endsAt)
            ->andWhere('r.locker = :locker')
            ->setParameter('locker', $locker);

        if ($excludeReservationId !== null) {
            $qb->andWhere('r.id != :excludeId')->setParameter('excludeId', $excludeReservationId);
        }

        return $qb->getQuery()->getResult();
    }

    public function lockerIdsHoldingSlot(\DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt, ?array $lockerIds = null): array
    {
        if ($lockerIds === []) {
            return [];
        }

        $qb = $this->holdingSlotOverlapping($startsAt, $endsAt)
            ->select('DISTINCT IDENTITY(r.locker) AS lockerId');

        if ($lockerIds !== null) {
            $qb->andWhere('r.locker IN (:lockerIds)')->setParameter('lockerIds', $lockerIds);
        }

        return array_map('intval', $qb->getQuery()->getSingleColumnResult());
    }

    /**
     * Reservations holding a slot (PENDING, CONFIRMED, ACTIVE) whose window
     * overlaps [startsAt, endsAt): existing.startsAt < new.endsAt AND
     * existing.endsAt > new.startsAt. Served by idx_reservation_locker_window
     * for one locker, by idx_reservation_status_ends_at for every locker.
     */
    private function holdingSlotOverlapping(\DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt): QueryBuilder
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.status IN (:activeStatuses)')
            ->andWhere('r.startsAt < :endsAt')
            ->andWhere('r.endsAt > :startsAt')
            ->setParameter('activeStatuses', array_map(static fn (ReservationStatus $s): string => $s->value, ReservationStatus::slotHolding()))
            ->setParameter('startsAt', $startsAt)
            ->setParameter('endsAt', $endsAt);
    }

    /**
     * True when a confirmed/active reservation currently occupies the locker (now within its window).
     */
    public function hasOccupyingReservation(Locker $locker, \DateTimeImmutable $now): bool
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.locker = :locker')
            ->andWhere('r.status IN (:occupying)')
            ->andWhere('r.startsAt <= :now')
            ->andWhere('r.endsAt > :now')
            ->setParameter('locker', $locker)
            ->setParameter('occupying', [ReservationStatus::CONFIRMED->value, ReservationStatus::ACTIVE->value])
            ->setParameter('now', $now)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /**
     * True when the locker still has a *paid* reservation that has not ended yet
     * (a current or upcoming confirmed commitment). PENDING holds are tentative
     * and intentionally do not reserve the locker.
     */
    public function hasActiveReservation(Locker $locker, \DateTimeImmutable $now): bool
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.locker = :locker')
            ->andWhere('r.status IN (:confirmed)')
            ->andWhere('r.endsAt > :now')
            ->setParameter('locker', $locker)
            ->setParameter('confirmed', [ReservationStatus::CONFIRMED->value, ReservationStatus::ACTIVE->value])
            ->setParameter('now', $now)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function hasOtherActiveReservation(Locker $locker, int $excludeReservationId): bool
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.locker = :locker')
            ->andWhere('r.status = :active')
            ->andWhere('r.id != :excludeId')
            ->setParameter('locker', $locker)
            ->setParameter('active', ReservationStatus::ACTIVE->value)
            ->setParameter('excludeId', $excludeReservationId)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /**
     * Finds an existing PENDING reservation for the exact same customer/locker/slot,
     * used to make POST /api/payments/intents idempotent on duplicate submits.
     */
    public function findReusablePending(
        Customer $customer,
        Locker $locker,
        \DateTimeImmutable $startsAt,
        \DateTimeImmutable $endsAt,
    ): ?Reservation {
        return $this->createQueryBuilder('r')
            ->andWhere('r.customer = :customer')
            ->andWhere('r.locker = :locker')
            ->andWhere('r.startsAt = :startsAt')
            ->andWhere('r.endsAt = :endsAt')
            ->andWhere('r.status = :pending')
            ->setParameter('customer', $customer)
            ->setParameter('locker', $locker)
            ->setParameter('startsAt', $startsAt)
            ->setParameter('endsAt', $endsAt)
            ->setParameter('pending', ReservationStatus::PENDING->value)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Returns PENDING reservations created before $threshold that were never paid,
     * so they can be expired and the locker freed.
     *
     * @return list<Reservation>
     */
    public function findExpirablePending(\DateTimeImmutable $threshold, int $limit = 100): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.status = :pending')
            ->andWhere('r.createdAt <= :threshold')
            ->setParameter('pending', ReservationStatus::PENDING->value)
            ->setParameter('threshold', $threshold)
            ->orderBy('r.createdAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findEndedConfirmed(\DateTimeImmutable $now, int $limit = 100): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.status = :confirmed')
            ->andWhere('r.endsAt <= :now')
            ->setParameter('confirmed', ReservationStatus::CONFIRMED->value)
            ->setParameter('now', $now)
            ->orderBy('r.endsAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findOverdueActive(\DateTimeImmutable $endedBefore, int $limit = 100): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.status = :active')
            ->andWhere('r.endsAt <= :endedBefore')
            ->setParameter('active', ReservationStatus::ACTIVE->value)
            ->setParameter('endedBefore', $endedBefore)
            ->orderBy('r.endsAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findActiveEndingBefore(\DateTimeImmutable $endsBefore, int $limit = 100): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.status = :active')
            ->andWhere('r.endsAt <= :endsBefore')
            ->andWhere('r.lastReminder <> :last')
            ->setParameter('active', ReservationStatus::ACTIVE->value)
            ->setParameter('endsBefore', $endsBefore)
            ->setParameter('last', ReservationReminder::OVERTIME->value)
            ->orderBy('r.endsAt', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findRetryableOvertimeCharges(\DateTimeImmutable $attemptedBefore, int $maxAttempts, int $limit = 100): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.status = :completed')
            ->andWhere('r.overtimePaymentStatus = :failed')
            ->andWhere('r.overtimeAmountCents > 0')
            ->andWhere('r.overtimeChargeAttempts < :maxAttempts')
            ->andWhere('r.overtimeChargeAttemptedAt IS NULL OR r.overtimeChargeAttemptedAt <= :attemptedBefore')
            ->setParameter('completed', ReservationStatus::COMPLETED->value)
            ->setParameter('failed', PaymentStatus::FAILED->value)
            ->setParameter('maxAttempts', $maxAttempts)
            ->setParameter('attemptedBefore', $attemptedBefore)
            ->orderBy('r.overtimeChargeAttemptedAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function hasOutstandingOvertime(Customer $customer): bool
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.customer = :customer')
            ->andWhere('r.status = :completed')
            ->andWhere('r.overtimeAmountCents > 0')
            ->andWhere('r.overtimePaymentStatus IN (:outstanding)')
            ->setParameter('customer', $customer)
            ->setParameter('completed', ReservationStatus::COMPLETED->value)
            ->setParameter('outstanding', array_map(static fn (PaymentStatus $s): string => $s->value, Reservation::OUTSTANDING_OVERTIME_STATUSES))
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /**
     * @return Reservation[]
     */
    public function findUpcomingForLocker(Locker $locker, \DateTimeImmutable $now, int $limit = 10): array
    {
        return $this->createQueryBuilder('r')
            ->leftJoin('r.customer', 'c')->addSelect('c')
            ->andWhere('r.locker = :locker')
            ->andWhere('r.startsAt > :now')
            ->setParameter('locker', $locker)
            ->setParameter('now', $now)
            ->orderBy('r.startsAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Reservation[]
     */
    public function findCurrentForLocker(Locker $locker, \DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('r')
            ->leftJoin('r.customer', 'c')->addSelect('c')
            ->andWhere('r.locker = :locker')
            ->andWhere('r.startsAt <= :now')
            ->andWhere('r.endsAt >= :now')
            ->setParameter('locker', $locker)
            ->setParameter('now', $now)
            ->orderBy('r.startsAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Reservation[]
     */
    public function findHistoryForLocker(Locker $locker, \DateTimeImmutable $now, int $limit = 20): array
    {
        return $this->createQueryBuilder('r')
            ->leftJoin('r.customer', 'c')->addSelect('c')
            ->andWhere('r.locker = :locker')
            ->andWhere('r.endsAt < :now')
            ->setParameter('locker', $locker)
            ->setParameter('now', $now)
            ->orderBy('r.endsAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Reservations listed by the admin API (#108, #88). $scope restricts them
     * to the lockers of one company (operators); null means every company
     * (platform admins). Order: with a period, current (by start), upcoming
     * (soonest first), past (latest end first); otherwise latest start first.
     *
     * @return Paginator<Reservation>
     */
    public function paginateForAdmin(?Company $scope, AdminReservationFilters $filters, \DateTimeImmutable $now, int $offset, ?int $limit): Paginator
    {
        $qb = $this->adminSearch($scope, $filters, $now)
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }

    /**
     * Same search, without pagination, for the CSV export (#88): at most $max rows.
     *
     * @return list<Reservation>
     */
    public function searchForAdmin(?Company $scope, AdminReservationFilters $filters, \DateTimeImmutable $now, int $max): array
    {
        return $this->adminSearch($scope, $filters, $now)
            ->setMaxResults($max)
            ->getQuery()
            ->getResult();
    }

    private function adminSearch(?Company $scope, AdminReservationFilters $filters, \DateTimeImmutable $now): QueryBuilder
    {
        $qb = $this->adminQuery($scope);

        if ($filters->q !== null) {
            $q = $filters->q;
            $id = preg_match('/^(?:RES-)?(\d+)$/i', $q, $m) === 1 ? (int) $m[1] : null;
            $like = '%'.addcslashes(mb_strtolower($q), '%_\\').'%';
            $text = 'LOWER(c.email) LIKE :q OR LOWER(c.firstname) LIKE :q OR LOWER(c.lastname) LIKE :q OR LOWER(CONCAT(c.firstname, \' \', c.lastname)) LIKE :q';
            $qb->andWhere($id !== null ? sprintf('r.id = :qId OR %s', $text) : $text)->setParameter('q', $like);
            if ($id !== null) {
                $qb->setParameter('qId', $id);
            }
        }
        if ($filters->statuses !== []) {
            $qb->andWhere('r.status IN (:statuses)')
                ->setParameter('statuses', array_map(static fn (ReservationStatus $s): string => $s->value, $filters->statuses));
        }
        foreach (['companyId' => 'b.company', 'lockerBayId' => 'b.id', 'lockerId' => 'l.id', 'customerId' => 'c.id'] as $filter => $field) {
            if ($filters->{$filter} !== null) {
                $qb->andWhere(sprintf('%s = :%s', $field, $filter))->setParameter($filter, $filters->{$filter});
            }
        }
        if ($filters->from !== null) {
            $qb->andWhere('r.endsAt >= :from')->setParameter('from', $filters->from);
        }
        if ($filters->to !== null) {
            $qb->andWhere('r.startsAt <= :to')->setParameter('to', $filters->to);
        }
        if ($filters->overtimeOutstanding) {
            $qb->andWhere('r.status = :completed AND r.overtimeAmountCents > 0 AND r.overtimePaymentStatus IN (:outstanding)')
                ->setParameter('completed', ReservationStatus::COMPLETED->value)
                ->setParameter('outstanding', array_map(static fn (PaymentStatus $s): string => $s->value, Reservation::OUTSTANDING_OVERTIME_STATUSES));
        }
        if ($filters->disputed) {
            $qb->andWhere('r.disputeStatus != :noDispute')->setParameter('noDispute', DisputeStatus::NONE->value);
        }
        if ($filters->openIncident) {
            $qb->andWhere(sprintf('EXISTS (SELECT 1 FROM %s i WHERE i.reservation = r AND i.status IN (:unresolved))', Incident::class))
                ->setParameter('unresolved', array_map(static fn (IncidentStatus $s): string => $s->value, IncidentStatus::unresolved()));
        }

        match ($filters->period) {
            AdminReservationFilters::PERIOD_CURRENT => $qb->andWhere('r.startsAt <= :now AND r.endsAt >= :now')->orderBy('r.startsAt', 'ASC'),
            AdminReservationFilters::PERIOD_UPCOMING => $qb->andWhere('r.startsAt > :now')->orderBy('r.startsAt', 'ASC'),
            AdminReservationFilters::PERIOD_PAST => $qb->andWhere('r.endsAt < :now')->orderBy('r.endsAt', 'DESC'),
            default => $qb->orderBy('r.startsAt', 'DESC'),
        };
        if ($filters->period !== null) {
            $qb->setParameter('now', $now);
        }

        return $qb->addOrderBy('r.id', 'ASC');
    }

    /**
     * The reservation with this id when its locker is inside the scope (see paginateForAdmin()).
     */
    public function findOneForAdmin(int $id, ?Company $scope): ?Reservation
    {
        return $this->adminQuery($scope)
            ->andWhere('r.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function adminQuery(?Company $scope): QueryBuilder
    {
        $qb = $this->createQueryBuilder('r')
            ->innerJoin('r.locker', 'l')->addSelect('l')
            ->innerJoin('l.lockerBay', 'b')->addSelect('b')
            ->leftJoin('b.company', 'co')->addSelect('co')
            ->leftJoin('r.customer', 'c')->addSelect('c');

        if ($scope !== null) {
            $qb->andWhere('b.company = :scope')->setParameter('scope', $scope);
        }

        return $qb;
    }
}
