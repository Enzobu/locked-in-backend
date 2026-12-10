<?php

namespace App\Identity\Application\CreateBackOfficeUser;

use App\Catalog\Domain\Exception\UnknownCatalogReference;
use App\Catalog\Domain\Repository\CompanyRepositoryInterface;
use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Identity\Domain\Repository\UserRepositoryInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Creates a back-office account attached to a company.
 */
final class CreateBackOfficeUser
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
    public function __invoke(CreateBackOfficeUserCommand $command): User
    {
        $company = $this->companies->findById($command->companyId)
            ?? throw UnknownCatalogReference::of('Company', $command->companyId);

        $email = strtolower(trim($command->email));
        if ($this->users->findOneByEmail($email) !== null) {
            throw new EmailAlreadyInUse($email);
        }

        $user = (new User())
            ->setEmail($email)
            ->setFirstname($command->firstname)
            ->setLastname($command->lastname)
            ->setCompany($company)
            ->setRoles($command->roles);
        $user->setPassword($this->passwordHasher->hashPassword($user, $command->plainPassword));

        $this->users->save($user);

        return $user;
    }
}
