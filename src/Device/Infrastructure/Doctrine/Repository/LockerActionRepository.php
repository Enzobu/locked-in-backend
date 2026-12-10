<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Doctrine\Repository;

use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Repository\LockerActionRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Not a ServiceEntityRepository on purpose: LockerAction does not declare a
 * repositoryClass, so the entity keeps no dependency on Infrastructure.
 */
final class LockerActionRepository implements LockerActionRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function save(LockerAction $action): void
    {
        $this->entityManager->persist($action);
        $this->entityManager->flush();
    }
}
