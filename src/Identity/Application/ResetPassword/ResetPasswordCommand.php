<?php

namespace App\Identity\Application\ResetPassword;

use App\Identity\Domain\Enum\AccountType;

final readonly class ResetPasswordCommand
{
    public function __construct(
        public string $token,
        public string $plainPassword,
        public AccountType $accountType,
    ) {
    }
}
