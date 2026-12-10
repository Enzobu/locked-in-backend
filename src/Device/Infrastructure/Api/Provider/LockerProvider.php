<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Catalog\Domain\Entity\Locker;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Loads the locker targeted by a Device operation. Returning null makes API
 * Platform answer 404.
 *
 * @implements ProviderInterface<Locker>
 */
final class LockerProvider implements ProviderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?Locker
    {
        $id = $uriVariables['id'] ?? null;

        return is_numeric($id) ? $this->entityManager->find(Locker::class, (int) $id) : null;
    }
}
