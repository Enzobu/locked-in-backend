<?php

namespace App\Payment\Infrastructure\Doctrine\Repository;

use App\Catalog\Domain\Entity\Company;
use App\Payment\Domain\Entity\Payout;
use App\Payment\Domain\Enum\PayoutStatus;
use App\Payment\Domain\Repository\PayoutRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;

final class PayoutRepository implements PayoutRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function findByCompanyAndPeriod(Company $company, \DateTimeImmutable $periodStart): ?Payout
    {
        return $this->em->getRepository(Payout::class)->findOneBy(['company' => $company, 'periodStart' => $periodStart]);
    }

    public function findLatest(Company $company): ?Payout
    {
        return $this->em->getRepository(Payout::class)->findOneBy(['company' => $company], ['periodStart' => 'DESC']);
    }

    public function findToTransfer(int $limit = 100): array
    {
        /** @var list<Payout> $payouts */
        $payouts = $this->em->createQueryBuilder()
            ->select('p')
            ->from(Payout::class, 'p')
            ->andWhere('p.status IN (:statuses)')
            ->setParameter('statuses', PayoutStatus::toTransfer())
            ->orderBy('p.periodStart', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $payouts;
    }

    public function save(Payout $payout): void
    {
        $this->em->persist($payout);
        $this->em->flush();
    }

    /**
     * Payouts of the scope (all companies for null), latest period first.
     *
     * @return Paginator<Payout>
     */
    public function paginateForAdmin(?Company $scope, ?int $companyId, int $offset, ?int $limit): Paginator
    {
        $qb = $this->adminQuery($scope);
        if ($companyId !== null) {
            $qb->andWhere('IDENTITY(p.company) = :companyId')->setParameter('companyId', $companyId);
        }
        $qb->setFirstResult($offset)->setMaxResults($limit);

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }

    public function findOneForAdmin(int $id, ?Company $scope): ?Payout
    {
        /** @var Payout|null $payout */
        $payout = $this->adminQuery($scope)
            ->andWhere('p.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();

        return $payout;
    }

    private function adminQuery(?Company $scope): QueryBuilder
    {
        $qb = $this->em->createQueryBuilder()
            ->select('p', 'c')
            ->from(Payout::class, 'p')
            ->innerJoin('p.company', 'c')
            ->orderBy('p.periodStart', 'DESC')
            ->addOrderBy('p.id', 'DESC');
        if ($scope !== null) {
            $qb->andWhere('p.company = :scope')->setParameter('scope', $scope);
        }

        return $qb;
    }
}
