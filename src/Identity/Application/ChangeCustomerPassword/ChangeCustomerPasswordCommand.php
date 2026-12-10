<?php

namespace App\Identity\Application\ChangeCustomerPassword;

final readonly class ChangeCustomerPasswordCommand
{
    public function __construct(
        public string $currentPassword,
        public string $newPassword,
    ) {
    }
}
