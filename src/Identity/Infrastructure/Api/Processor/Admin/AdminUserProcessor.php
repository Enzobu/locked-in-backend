<?php

namespace App\Identity\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Identity\Application\AdminScope;
use App\Identity\Application\ChangeAccountActivation\ChangeAccountActivation;
use App\Identity\Application\CreateBackOfficeUser\CreateBackOfficeUser;
use App\Identity\Application\UpdateBackOfficeUser\UpdateBackOfficeUser;
use App\Identity\Domain\Entity\User;
use App\Identity\Infrastructure\Api\Dto\Admin\CreateBackOfficeUserInput;
use App\Identity\Infrastructure\Api\Dto\Admin\UpdateBackOfficeUserInput;
use App\Identity\Infrastructure\Api\IdentityHttpErrors;
use App\Identity\Infrastructure\Api\Resource\Admin\AdminUserResource;
use App\Identity\Infrastructure\Doctrine\Repository\UserRepository;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Writes on /api/admin/users (platform admins): creation, update,
 * deactivation, reactivation.
 *
 * @implements ProcessorInterface<CreateBackOfficeUserInput|UpdateBackOfficeUserInput|null, AdminUserResource>
 */
final class AdminUserProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly CreateBackOfficeUser $createUser,
        private readonly UpdateBackOfficeUser $updateUser,
        private readonly ChangeAccountActivation $activation,
        private readonly AdminScope $scope,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminUserResource
    {
        if ($data instanceof CreateBackOfficeUserInput) {
            return AdminUserResource::fromEntity(IdentityHttpErrors::call(fn () => ($this->createUser)($data->toCommand())));
        }

        $user = $this->load($uriVariables);

        $user = IdentityHttpErrors::call(fn () => match ($operation->getName()) {
            'api_admin_users_deactivate' => $this->activation->deactivateUser($user, $this->scope->user()),
            'api_admin_users_reactivate' => $this->activation->reactivateUser($user),
            default => ($this->updateUser)($user, $this->updateInput($data)->toCommand()),
        });

        return AdminUserResource::fromEntity($user);
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    private function load(array $uriVariables): User
    {
        $id = PaginatedCollection::id($uriVariables);

        return ($id !== null ? $this->users->findById($id) : null)
            ?? throw new NotFoundHttpException('Back-office user not found.');
    }

    private function updateInput(mixed $data): UpdateBackOfficeUserInput
    {
        \assert($data instanceof UpdateBackOfficeUserInput);

        return $data;
    }
}
