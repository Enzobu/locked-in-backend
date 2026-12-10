<?php

namespace App\Booking\Infrastructure\Doctrine\Repository;

use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\IncidentStatus;
use App\Booking\Domain\Enum\IncidentType;
use App\Booking\Domain\Repository\IncidentRepositoryInterface;
use App\Catalog\Domain\Entity\Company;
use App\Identity\Domain\Entity\Customer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * Incidents (#99): persistence for the use cases, and the queries of the
 * customer and admin APIs.
 */
final class IncidentRepository implements IncidentRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function findById(int $id): ?Incident
    {
        return $this->entityManager->find(Incident::class, $id);
    }

    public function findUnresolved(Reservation $reservation, ?IncidentType $type = null): ?Incident
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select('i')
            ->from(Incident::class, 'i')
            ->andWhere('i.reservation = :reservation')
            ->andWhere('i.status IN (:unresolved)')
            ->setParameter('reservation', $reservation)
            ->setParameter('unresolved', array_map(static fn (IncidentStatus $s) => $s->value, IncidentStatus::unresolved()))
            ->orderBy('i.id', 'ASC')
            ->setMaxResults(1);
        if ($type !== null) {
            $qb->andWhere('i.type = :type')->setParameter('type', $type->value);
        }

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function findByReservation(Reservation $reservation): array
    {
        return $this->entityManager->getRepository(Incident::class)->findBy(['reservation' => $reservation], ['id' => 'ASC']);
    }

    public function save(Incident $incident): void
    {
        $this->entityManager->persist($incident);
        $this->entityManager->flush();
    }

    /**
     * The customer's incidents, latest first.
     *
     * @return Paginator<Incident>
     */
    public function paginateOwnedBy(Customer $customer, ?int $reservationId, int $offset, ?int $limit): Paginator
    {
        $qb = $this->withRelations()
            ->andWhere('r.customer = :customer')
            ->setParameter('customer', $customer)
            ->orderBy('i.createdAt', 'DESC')
            ->addOrderBy('i.id', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);
        if ($reservationId !== null) {
            $qb->andWhere('r.id = :reservationId')->setParameter('reservationId', $reservationId);
        }

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }

    public function findOneOwnedBy(int $id, Customer $customer): ?Incident
    {
        return $this->withRelations()
            ->andWhere('i.id = :id')
            ->andWhere('r.customer = :customer')
            ->setParameter('id', $id)
            ->setParameter('customer', $customer)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Incidents on the lockers of the scope (null: every company), unresolved
     * first, then latest first.
     *
     * @param array{status?: IncidentStatus|null, type?: IncidentType|null, companyId?: int|null, lockerBayId?: int|null, lockerId?: int|null, reservationId?: int|null} $filters
     *
     * @return Paginator<Incident>
     */
    public function paginateForAdmin(?Company $scope, array $filters, int $offset, ?int $limit): Paginator
    {
        $qb = $this->adminQuery($scope)
            ->addSelect('CASE WHEN i.status = :resolved THEN 1 ELSE 0 END AS HIDDEN resolvedLast')
            ->setParameter('resolved', IncidentStatus::RESOLVED->value)
            ->orderBy('resolvedLast', 'ASC')
            ->addOrderBy('i.createdAt', 'DESC')
            ->addOrderBy('i.id', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if (($filters['status'] ?? null) !== null) {
            $qb->andWhere('i.status = :status')->setParameter('status', $filters['status']->value);
        }
        if (($filters['type'] ?? null) !== null) {
            $qb->andWhere('i.type = :type')->setParameter('type', $filters['type']->value);
        }
        foreach (['companyId' => 'b.company', 'lockerBayId' => 'b.id', 'lockerId' => 'l.id', 'reservationId' => 'r.id'] as $filter => $field) {
            if (($filters[$filter] ?? null) !== null) {
                $qb->andWhere(sprintf('%s = :%s', $field, $filter))->setParameter($filter, $filters[$filter]);
            }
        }

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }

    public function findOneForAdmin(int $id, ?Company $scope): ?Incident
    {
        return $this->adminQuery($scope)
            ->andWhere('i.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function adminQuery(?Company $scope): QueryBuilder
    {
        $qb = $this->withRelations()
            ->leftJoin('i.acknowledgedBy', 'ack')->addSelect('ack')
            ->leftJoin('i.resolvedBy', 'res')->addSelect('res');
        if ($scope !== null) {
            $qb->andWhere('b.company = :scope')->setParameter('scope', $scope);
        }

        return $qb;
    }

    private function withRelations(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('i', 'r', 'l', 'b', 'c')
            ->from(Incident::class, 'i')
            ->innerJoin('i.reservation', 'r')
            ->innerJoin('i.locker', 'l')
            ->innerJoin('l.lockerBay', 'b')
            ->innerJoin('r.customer', 'c');
    }
}
