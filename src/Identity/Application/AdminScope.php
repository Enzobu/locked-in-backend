<?php

namespace App\Identity\Application;

use App\Catalog\Domain\Entity\Company;
use App\Identity\Domain\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Data scope of the authenticated back-office user (#61, #108).
 *
 * ROLE_ADMIN sees the whole platform: company() is null. Every other
 * back-office user (ROLE_OPERATOR) only sees its own company. The admin API
 * providers and processors of every module apply this scope in their queries,
 * so an out-of-scope record is simply not found (404).
 */
final class AdminScope
{
    public function __construct(
        private readonly Security $security,
    ) {
    }

    public function user(): User
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            // The admin firewall only lets back-office users through.
            throw new AccessDeniedException('A back-office account is required.');
        }

        return $user;
    }

    public function isPlatformWide(): bool
    {
        return $this->security->isGranted('ROLE_ADMIN');
    }

    /**
     * The only company the user may see, or null for platform-wide access.
     */
    public function company(): ?Company
    {
        $user = $this->user();
        if ($this->isPlatformWide()) {
            return null;
        }

        // Defensive: an operator without company sees nothing rather than everything.
        return $user->getCompany() ?? throw new AccessDeniedException('This back-office account has no company.');
    }

    /**
     * True when the company is inside the user's scope.
     */
    public function allows(?Company $company): bool
    {
        $scope = $this->company();

        return $scope === null || ($company !== null && $company->getId() === $scope->getId());
    }
}
