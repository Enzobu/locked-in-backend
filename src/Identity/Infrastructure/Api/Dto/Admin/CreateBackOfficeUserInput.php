<?php

namespace App\Identity\Infrastructure\Api\Dto\Admin;

use App\Identity\Application\CreateBackOfficeUser\CreateBackOfficeUserCommand;
use App\Identity\Infrastructure\Validator\PasswordPolicy;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /api/admin/users.
 */
final class CreateBackOfficeUserInput
{
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Email(normalizer: 'trim')]
    #[Assert\Length(max: 180, normalizer: 'trim')]
    public ?string $email = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[PasswordPolicy]
    public ?string $password = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $firstname = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $lastname = null;

    #[Assert\NotNull]
    #[Assert\Positive]
    public ?int $companyId = null;

    /** @var list<string>|null */
    #[Assert\Choice(choices: BackOfficeRoles::ASSIGNABLE, multiple: true)]
    public ?array $roles = null;

    public function toCommand(): CreateBackOfficeUserCommand
    {
        return new CreateBackOfficeUserCommand(
            email: (string) $this->email,
            plainPassword: (string) $this->password,
            firstname: trim((string) $this->firstname),
            lastname: trim((string) $this->lastname),
            companyId: (int) $this->companyId,
            roles: array_values(array_unique($this->roles ?? [])),
        );
    }
}
