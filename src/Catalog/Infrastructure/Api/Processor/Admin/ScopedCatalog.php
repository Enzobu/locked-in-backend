<?php

namespace App\Catalog\Infrastructure\Api\Processor\Admin;

use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Infrastructure\Doctrine\Repository\LockerBayRepository;
use App\Catalog\Infrastructure\Doctrine\Repository\LockerRepository;
use App\Identity\Application\AdminScope;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Loads the bay or locker targeted by an admin write, inside the user's scope:
 * a record of another company is not found (404), as in the providers.
 */
final class ScopedCatalog
{
    public function __construct(
        private readonly LockerBayRepository $lockerBays,
        private readonly LockerRepository $lockers,
        private readonly AdminScope $scope,
    ) {
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    public function lockerBay(array $uriVariables): LockerBay
    {
        $id = PaginatedCollection::id($uriVariables);

        return ($id !== null ? $this->lockerBays->findOneForAdmin($id, $this->scope->company()) : null)
            ?? throw new NotFoundHttpException('Locker bay not found.');
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    public function locker(array $uriVariables): Locker
    {
        $id = PaginatedCollection::id($uriVariables);

        return ($id !== null ? $this->lockers->findOneForAdmin($id, $this->scope->company()) : null)
            ?? throw new NotFoundHttpException('Locker not found.');
    }
}
