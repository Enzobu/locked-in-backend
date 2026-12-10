<?php

namespace App\Identity\Application\UpdateBackOfficeUser;

use App\Catalog\Domain\Exception\UnknownCatalogReference;
use App\Catalog\Domain\Repository\CompanyRepositoryInterface;
use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Identity\Domain\Repository\UserRepositoryInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Updates a back-office account: identity, company, roles, password.
 */
final class UpdateBackOfficeUser
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly CompanyRepositoryInterface $companies,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    /**
     * @throws EmailAlreadyInUse|UnknownCatalogReference
     */
    public function __invoke(User $user, UpdateBackOfficeUserCommand $command): User
    {
        if ($command->email !== null) {
            $email = strtolower(trim($command->email));
            $owner = $this->users->findOneByEmail($email);
            if ($owner !== null && $owner !== $user) {
                throw new EmailAlreadyInUse($email);
            }
            $user->setEmail($email);
        }
        if ($command->firstname !== null) {
            $user->setFirstname($command->firstname);
        }
        if ($command->lastname !== null) {
            $user->setLastname($command->lastname);
        }
        if ($command->companyId !== null) {
            $user->setCompany(
                $this->companies->findById($command->companyId)
                    ?? throw UnknownCatalogReference::of('Company', $command->companyId),
            );
        }
        if ($command->roles !== null) {
            $user->setRoles($command->roles);
        }
        if ($command->plainPassword !== null) {
            $user->setPassword($this->passwordHasher->hashPassword($user, $command->plainPassword));
            $user->revokeSessions();
        }

        $this->users->save($user);

        return $user;
    }
}
