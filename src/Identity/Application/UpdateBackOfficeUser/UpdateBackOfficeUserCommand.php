<?php

namespace App\Identity\Application\UpdateBackOfficeUser;

/**
 * Partial update: a null field is left unchanged.
 */
final readonly class UpdateBackOfficeUserCommand
{
    /**
     * @param list<string>|null $roles stored roles: ROLE_ADMIN and/or ROLE_OPERATOR
     */
    public function __construct(
        public ?string $email = null,
        public ?string $plainPassword = null,
        public ?string $firstname = null,
        public ?string $lastname = null,
        public ?int $companyId = null,
        public ?array $roles = null,
    ) {
    }
}
