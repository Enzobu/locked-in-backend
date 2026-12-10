<?php

namespace App\Tests\Double\Identity;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\LegalAcceptance;
use App\Identity\Domain\Repository\LegalAcceptanceRepositoryInterface;

final class InMemoryLegalAcceptanceRepository implements LegalAcceptanceRepositoryInterface
{
    /** @var list<LegalAcceptance> */
    public array $acceptances = [];

    public function add(LegalAcceptance $acceptance): void
    {
        foreach ($this->acceptances as $existing) {
            if ($existing->getCustomer() === $acceptance->getCustomer()
                && $existing->getDocument() === $acceptance->getDocument()
                && $existing->getVersion() === $acceptance->getVersion()) {
                return;
            }
        }

        $this->acceptances[] = $acceptance;
    }

    public function findLatestByCustomer(Customer $customer): array
    {
        $latest = [];
        foreach ($this->findByCustomer($customer) as $acceptance) {
            $latest[$acceptance->getDocument()->value] = $acceptance;
        }

        return $latest;
    }

    public function findByCustomer(Customer $customer): array
    {
        return array_values(array_filter($this->acceptances, static fn (LegalAcceptance $acceptance): bool => $acceptance->getCustomer() === $customer));
    }
}
