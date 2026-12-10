<?php

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * The back-office user authenticated by the admin API firewall (JWT). Never parse the token by hand.
 */
final class CurrentBackOfficeUser
{
    public function __construct(
        private readonly Security $security,
    ) {
    }

    /**
     * @throws UnauthorizedHttpException when the caller is not an authenticated back-office user
     */
    public function get(): User
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            throw new UnauthorizedHttpException('Bearer', 'Unauthorized.');
        }

        return $user;
    }
}
