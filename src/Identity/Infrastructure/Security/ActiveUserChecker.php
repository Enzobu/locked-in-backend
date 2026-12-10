<?php

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

class ActiveUserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if (($user instanceof User || $user instanceof Customer) && $user->isDeleted()) {
            throw new CustomUserMessageAccountStatusException('Compte desactive. Contactez un administrateur.');
        }
    }

    public function checkPostAuth(UserInterface $user): void
    {
    }
}
