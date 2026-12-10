<?php

namespace App\Identity\Domain\Repository;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\LegalAcceptance;
use App\Identity\Domain\Enum\LegalDocument;

interface LegalAcceptanceRepositoryInterface
{
    /**
     * Stores the acceptance, unless the customer already accepted this
     * version of the document (the first acceptance is kept).
     */
    public function add(LegalAcceptance $acceptance): void;

    /**
     * The latest acceptance of each document by the customer.
     *
     * @return array<value-of<LegalDocument>, LegalAcceptance>
     */
    public function findLatestByCustomer(Customer $customer): array;

    /**
     * Every acceptance of the customer, oldest first.
     *
     * @return list<LegalAcceptance>
     */
    public function findByCustomer(Customer $customer): array;
}
