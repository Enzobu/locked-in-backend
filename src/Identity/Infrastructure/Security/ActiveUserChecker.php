<?php

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Account status checks, on login and on every request authenticated by JWT.
 *
 * Both run after the password check (checkPostAuth, #62): before it, telling
 * that an account is deactivated would reveal that the address has an account
 * to anyone.
 *
 * - Deactivated account: refused with an explicit message, only shown to
 *   whoever knows the password.
 * - Customer whose email is not verified: refused exactly like a wrong
 *   password. Otherwise registering an address and logging in with the chosen
 *   password would tell whether the address already had an account (the
 *   registration answer is the same in both cases).
 */
class ActiveUserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if (($user instanceof User || $user instanceof Customer) && $user->isDeleted()) {
            throw new CustomUserMessageAccountStatusException('Compte desactive. Contactez un administrateur.');
        }

        if ($user instanceof Customer && !$user->isEmailVerified()) {
            throw new BadCredentialsException('The email address of this account is not verified.');
        }
    }
}
