<?php

namespace App\Identity\Infrastructure\Api\Dto\Admin;

use App\Identity\Application\UpdateBackOfficeUser\UpdateBackOfficeUserCommand;
use App\Identity\Infrastructure\Validator\PasswordPolicy;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of PATCH /api/admin/users/{id}. An absent or null field is left unchanged.
 */
final class UpdateBackOfficeUserInput
{
    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Email(normalizer: 'trim')]
    #[Assert\Length(max: 180, normalizer: 'trim')]
    public ?string $email = null;

    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[PasswordPolicy]
    public ?string $password = null;

    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $firstname = null;

    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $lastname = null;

    #[Assert\Positive]
    public ?int $companyId = null;

    /** @var list<string>|null */
    #[Assert\Choice(choices: BackOfficeRoles::ASSIGNABLE, multiple: true)]
    public ?array $roles = null;

    public function toCommand(): UpdateBackOfficeUserCommand
    {
        return new UpdateBackOfficeUserCommand(
            email: $this->email,
            plainPassword: $this->password,
            firstname: $this->firstname !== null ? trim($this->firstname) : null,
            lastname: $this->lastname !== null ? trim($this->lastname) : null,
            companyId: $this->companyId,
            roles: $this->roles !== null ? array_values(array_unique($this->roles)) : null,
        );
    }
}
