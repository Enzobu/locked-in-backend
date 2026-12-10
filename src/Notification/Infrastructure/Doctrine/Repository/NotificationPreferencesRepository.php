<?php

namespace App\Notification\Infrastructure\Doctrine\Repository;

use App\Identity\Domain\Entity\Customer;
use App\Notification\Domain\Entity\NotificationPreferences;
use App\Notification\Domain\Repository\NotificationPreferencesRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Not a ServiceEntityRepository on purpose: NotificationPreferences does not
 * declare a repositoryClass, so the entity keeps no dependency on Infrastructure.
 */
final class NotificationPreferencesRepository implements NotificationPreferencesRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function findOneByCustomer(Customer $customer): ?NotificationPreferences
    {
        return $this->entityManager->getRepository(NotificationPreferences::class)->findOneBy(['customer' => $customer]);
    }

    public function save(NotificationPreferences $preferences): void
    {
        $this->entityManager->persist($preferences);
        $this->entityManager->flush();
    }
}
