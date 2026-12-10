<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Doctrine\Repository;

use App\Device\Domain\Entity\LockerEvent;
use App\Device\Domain\Repository\LockerEventRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Not a ServiceEntityRepository on purpose: LockerEvent does not declare a
 * repositoryClass, so the entity keeps no dependency on Infrastructure.
 */
final class LockerEventRepository implements LockerEventRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function save(LockerEvent $event): void
    {
        $this->entityManager->persist($event);
        $this->entityManager->flush();
    }
}
