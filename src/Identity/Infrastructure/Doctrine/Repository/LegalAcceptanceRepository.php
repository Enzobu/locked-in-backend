<?php

namespace App\Identity\Infrastructure\Doctrine\Repository;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\LegalAcceptance;
use App\Identity\Domain\Repository\LegalAcceptanceRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Not a ServiceEntityRepository: LegalAcceptance does not declare a
 * repositoryClass, so the entity keeps no dependency on Infrastructure.
 */
final class LegalAcceptanceRepository implements LegalAcceptanceRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function add(LegalAcceptance $acceptance): void
    {
        $existing = $this->entityManager->getRepository(LegalAcceptance::class)->findOneBy([
            'customer' => $acceptance->getCustomer(),
            'document' => $acceptance->getDocument(),
            'version' => $acceptance->getVersion(),
        ]);
        if ($existing !== null) {
            return;
        }

        $this->entityManager->persist($acceptance);
        $this->entityManager->flush();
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
        return $this->entityManager->getRepository(LegalAcceptance::class)->findBy(
            ['customer' => $customer],
            ['acceptedAt' => 'ASC', 'id' => 'ASC'],
        );
    }
}
