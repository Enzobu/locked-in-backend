<?php

namespace App\Device\Infrastructure\Doctrine\Admin;

use App\Device\Domain\Enum\LockerEventType;
use App\Catalog\Domain\Entity\Company;
use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Entity\LockerEvent;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * Locker actions and events read by the admin API, most recent first. $scope
 * restricts them to the lockers of one company (operators); null means every
 * company (platform admins).
 */
final class AdminLockerActivityQuery
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @return Paginator<LockerAction>
     */
    public function paginateActions(?Company $scope, ?int $lockerId, int $offset, ?int $limit, bool $remoteOnly = false): Paginator
    {
        $qb = $this->query(LockerAction::class, 'a', $scope, $lockerId);
        if ($remoteOnly) {
            // Opened by a back-office user (#89).
            $qb->andWhere('a.requestedByUser IS NOT NULL');
        }
        $qb
            ->orderBy('a.requestedAt', 'DESC')
            ->addOrderBy('a.id', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }

    public function findAction(int $id, ?Company $scope): ?LockerAction
    {
        return $this->query(LockerAction::class, 'a', $scope, null)
            ->andWhere('a.id = :id')->setParameter('id', $id)
            ->getQuery()->getOneOrNullResult();
    }

    /**
     * @return Paginator<LockerEvent>
     */
    public function paginateEvents(?Company $scope, ?int $lockerId, int $offset, ?int $limit, ?string $type = null, bool $alertsOnly = false): Paginator
    {
        $qb = $this->query(LockerEvent::class, 'e', $scope, $lockerId);
        if ($type !== null) {
            $qb->andWhere('e.type = :type')->setParameter('type', $type);
        }
        if ($alertsOnly) {
            $qb->andWhere('e.type IN (:alerts)')->setParameter('alerts', array_map(static fn (LockerEventType $alert): string => $alert->value, LockerEventType::alerts()));
        }
        $qb
            ->orderBy('e.occurredAt', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }

    public function findEvent(int $id, ?Company $scope): ?LockerEvent
    {
        return $this->query(LockerEvent::class, 'e', $scope, null)
            ->andWhere('e.id = :id')->setParameter('id', $id)
            ->getQuery()->getOneOrNullResult();
    }

    /**
     * @param class-string $class
     */
    private function query(string $class, string $alias, ?Company $scope, ?int $lockerId): QueryBuilder
    {
        $qb = $this->em->createQueryBuilder()
            ->select($alias, 'l', 'b')
            ->from($class, $alias)
            ->innerJoin($alias.'.locker', 'l')
            ->innerJoin('l.lockerBay', 'b');

        if ($scope !== null) {
            $qb->andWhere('b.company = :scope')->setParameter('scope', $scope);
        }
        if ($lockerId !== null) {
            $qb->andWhere('l.id = :lockerId')->setParameter('lockerId', $lockerId);
        }

        return $qb;
    }
}
