<?php

namespace App\Identity\Infrastructure\Api\Dto;

use App\Identity\Application\ResetPassword\ResetPasswordCommand;
use App\Identity\Domain\Enum\AccountType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /api/password/reset and /api/admin/password/reset.
 */
final class ResetPasswordInput
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $token = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(min: PasswordRules::MIN_LENGTH, max: PasswordRules::MAX_LENGTH)]
    public ?string $password = null;

    public function toCommand(AccountType $accountType): ResetPasswordCommand
    {
        return new ResetPasswordCommand((string) $this->token, (string) $this->password, $accountType);
    }
}
