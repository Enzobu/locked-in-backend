<?php

namespace App\Identity\Infrastructure\Api\Dto\Admin;

/**
 * Roles an admin can grant to a back-office account. ROLE_OPERATOR is implied
 * for every account (User::getRoles()); ROLE_ADMIN gives platform-wide access.
 */
final class BackOfficeRoles
{
    public const ASSIGNABLE = ['ROLE_ADMIN', 'ROLE_OPERATOR'];
}
