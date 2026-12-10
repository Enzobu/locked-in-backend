<?php

declare(strict_types=1);

namespace App\Audit\Infrastructure\Doctrine;

use App\Audit\Domain\Entity\AuditLogEntry;
use App\Audit\Domain\Repository\AuditLogRepositoryInterface;
use App\Catalog\Domain\Entity\Company;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * Not a ServiceEntityRepository on purpose: AuditLogEntry does not declare a
 * repositoryClass, so the entity keeps no dependency on Infrastructure.
 */
final class AuditLogRepository implements AuditLogRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function add(AuditLogEntry $entry): void
    {
        // Recorded after a successful write: its processor already flushed.
        $this->em->persist($entry);
        $this->em->flush();
    }

    /**
     * Entries read by the admin API, most recent first. $scope restricts them
     * to the actions of the users of one company (operators); null means
     * every entry (platform admins).
     *
     * @return Paginator<AuditLogEntry>
     */
    public function paginate(?Company $scope, AuditLogFilters $filters, int $offset, ?int $limit): Paginator
    {
        $qb = $this->scoped($scope)
            ->orderBy('e.occurredAt', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if ($filters->actorId !== null) {
            $qb->andWhere('e.actorId = :actorId')->setParameter('actorId', $filters->actorId);
        }
        if ($filters->companyId !== null) {
            $qb->andWhere('e.companyId = :companyId')->setParameter('companyId', $filters->companyId);
        }
        if ($filters->resource !== null) {
            $qb->andWhere('e.resource = :resource')->setParameter('resource', $filters->resource);
        }
        if ($filters->resourceId !== null) {
            $qb->andWhere('e.resourceId = :resourceId')->setParameter('resourceId', $filters->resourceId);
        }
        if ($filters->since !== null) {
            $qb->andWhere('e.occurredAt >= :since')->setParameter('since', $filters->since);
        }
        if ($filters->until !== null) {
            $qb->andWhere('e.occurredAt < :until')->setParameter('until', $filters->until);
        }

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }

    public function find(int $id, ?Company $scope): ?AuditLogEntry
    {
        return $this->scoped($scope)
            ->andWhere('e.id = :id')->setParameter('id', $id)
            ->getQuery()->getOneOrNullResult();
    }

    private function scoped(?Company $scope): QueryBuilder
    {
        $qb = $this->em->createQueryBuilder()->select('e')->from(AuditLogEntry::class, 'e');
        if ($scope !== null) {
            $qb->andWhere('e.companyId = :scope')->setParameter('scope', $scope->getId());
        }

        return $qb;
    }
}
