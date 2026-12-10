<?php

namespace App\Payment\Infrastructure\Api\Admin;

use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Repository\CompanyRepositoryInterface;
use App\Identity\Application\AdminScope;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Companies inside the back-office user's scope, for the payout resources
 * (#98): every company for an admin, its own for an operator. A company out
 * of scope is not found (404), as everywhere in the admin API.
 */
final class PayoutCompanies
{
    public function __construct(
        private readonly CompanyRepositoryInterface $companies,
        private readonly EntityManagerInterface $em,
        private readonly AdminScope $scope,
    ) {
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    public function fromUri(array $uriVariables): Company
    {
        $id = $uriVariables['companyId'] ?? null;
        $company = (is_int($id) || (is_string($id) && ctype_digit($id))) ? $this->companies->findById((int) $id) : null;
        if ($company === null || !$this->scope->allows($company)) {
            throw new NotFoundHttpException('Not Found');
        }

        return $company;
    }

    /**
     * @return list<Company> by name
     */
    public function all(): array
    {
        $scope = $this->scope->company();
        if ($scope !== null) {
            return [$scope];
        }

        /** @var list<Company> $companies */
        $companies = $this->em->createQueryBuilder()
            ->select('c')
            ->from(Company::class, 'c')
            ->orderBy('c.name', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $companies;
    }
}
