<?php

namespace App\Payment\Infrastructure\Doctrine\Repository;

use App\Catalog\Domain\Entity\Company;
use App\Payment\Domain\Entity\PayoutAccount;
use App\Payment\Domain\Repository\PayoutAccountRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

final class PayoutAccountRepository implements PayoutAccountRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function findByCompany(Company $company): ?PayoutAccount
    {
        return $this->em->getRepository(PayoutAccount::class)->findOneBy(['company' => $company]);
    }

    /**
     * Payout accounts of the companies, by company id.
     *
     * @param list<int> $companyIds
     *
     * @return array<int, PayoutAccount>
     */
    public function findByCompanyIds(array $companyIds): array
    {
        if ($companyIds === []) {
            return [];
        }

        $accounts = [];
        foreach ($this->em->getRepository(PayoutAccount::class)->findBy(['company' => $companyIds]) as $account) {
            $accounts[(int) $account->getCompany()->getId()] = $account;
        }

        return $accounts;
    }

    public function save(PayoutAccount $account): void
    {
        $this->em->persist($account);
        $this->em->flush();
    }
}
