<?php

namespace App\Identity\Application\DeleteCustomerAccount;

final readonly class DeleteCustomerAccountCommand
{
    public function __construct(
        // Current password, asked again to confirm the deletion.
        public string $password,
    ) {
    }
}
