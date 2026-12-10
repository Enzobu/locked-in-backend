<?php

namespace App\Identity\Infrastructure\Security;

use App\Identity\Application\RefreshToken\RefreshTokens;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationSuccessEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Adds a refresh token to the login responses (#67):
 * `{"token": "<JWT>", "refreshToken": "<opaque>"}`.
 */
final class RefreshTokenOnLoginListener
{
    public function __construct(
        private readonly RefreshTokens $refreshTokens,
    ) {
    }

    #[AsEventListener(event: Events::AUTHENTICATION_SUCCESS)]
    public function __invoke(AuthenticationSuccessEvent $event): void
    {
        $account = $event->getUser();
        if (!$account instanceof Customer && !$account instanceof User) {
            return;
        }

        $data = $event->getData();
        $data['refreshToken'] = $this->refreshTokens->issue($account);
        $event->setData($data);
    }
}
