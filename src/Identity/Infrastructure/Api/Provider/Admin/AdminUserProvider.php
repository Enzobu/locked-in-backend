<?php

namespace App\Identity\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Identity\Domain\Entity\User;
use App\Identity\Infrastructure\Api\Resource\Admin\AdminUserResource;
use App\Identity\Infrastructure\Doctrine\Repository\UserRepository;
use App\Shared\Infrastructure\Api\PaginatedCollection;

/**
 * Reads back-office users for platform admins (the operations require ROLE_ADMIN).
 *
 * @implements ProviderInterface<AdminUserResource>
 */
final class AdminUserProvider implements ProviderInterface
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly PaginatedCollection $paginatedCollection,
    ) {
    }

    /**
     * @return AdminUserResource|iterable<AdminUserResource>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if ($operation instanceof CollectionOperationInterface) {
            $deleted = PaginatedCollection::boolFilter($context, 'deleted');
            $search = PaginatedCollection::stringFilter($context, 'q');

            return $this->paginatedCollection->provide(
                $operation,
                $context,
                fn (int $offset, ?int $limit) => $this->users->paginateForAdmin($deleted, $search, $offset, $limit),
                static fn (User $user) => AdminUserResource::fromEntity($user),
            );
        }

        $id = PaginatedCollection::id($uriVariables);
        $user = $id !== null ? $this->users->findById($id) : null;

        return $user !== null ? AdminUserResource::fromEntity($user) : null;
    }
}
