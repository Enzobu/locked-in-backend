<?php

namespace App\Identity\Infrastructure\Api\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Identity\Infrastructure\Api\Resource\BackOfficeUserResource;
use App\Identity\Infrastructure\Security\CurrentBackOfficeUser;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * @implements ProviderInterface<BackOfficeUserResource>
 */
final class CurrentBackOfficeUserProvider implements ProviderInterface
{
    public function __construct(
        private readonly CurrentBackOfficeUser $currentUser,
        private readonly RoleHierarchyInterface $roleHierarchy,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): BackOfficeUserResource
    {
        $user = $this->currentUser->get();

        // Effective roles let the back-office front hide what the user cannot
        // reach without duplicating the role hierarchy.
        $roles = $this->roleHierarchy->getReachableRoleNames($user->getRoles());
        sort($roles);

        return BackOfficeUserResource::fromEntity($user, array_values(array_unique($roles)));
    }
}
