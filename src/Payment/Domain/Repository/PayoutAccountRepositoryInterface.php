<?php

namespace App\Payment\Domain\Repository;

use App\Catalog\Domain\Entity\Company;
use App\Payment\Domain\Entity\PayoutAccount;

interface PayoutAccountRepositoryInterface
{
    public function findByCompany(Company $company): ?PayoutAccount;

    public function save(PayoutAccount $account): void;
}
