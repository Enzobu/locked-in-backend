<?php

namespace App\Identity\Application\CreateBackOfficeUser;

final readonly class CreateBackOfficeUserCommand
{
    /**
     * @param list<string> $roles stored roles: ROLE_ADMIN and/or ROLE_OPERATOR
     */
    public function __construct(
        public string $email,
        public string $plainPassword,
        public string $firstname,
        public string $lastname,
        public int $companyId,
        public array $roles = [],
    ) {
    }
}
