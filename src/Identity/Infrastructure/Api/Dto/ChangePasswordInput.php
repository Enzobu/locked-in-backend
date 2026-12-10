<?php

namespace App\Identity\Infrastructure\Api\Dto;

use App\Identity\Application\ChangeCustomerPassword\ChangeCustomerPasswordCommand;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /api/customers/me/password.
 */
final class ChangePasswordInput
{
    #[Assert\NotBlank]
    #[Assert\Length(max: PasswordRules::MAX_LENGTH)]
    public ?string $currentPassword = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(min: PasswordRules::MIN_LENGTH, max: PasswordRules::MAX_LENGTH)]
    public ?string $newPassword = null;

    public function toCommand(): ChangeCustomerPasswordCommand
    {
        return new ChangeCustomerPasswordCommand((string) $this->currentPassword, (string) $this->newPassword);
    }
}
