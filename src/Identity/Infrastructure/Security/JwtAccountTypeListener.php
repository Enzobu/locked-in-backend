<?php

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Lexik\Bundle\JWTAuthenticationBundle\Exception\InvalidTokenException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

/**
 * Binds every JWT to the kind of account it was issued for.
 *
 * Customer (`api`) and back-office (`api_admin`) firewalls share the same
 * signing key and both identify the account by its email. Without this guard,
 * a customer token whose email also exists as a back-office User would be
 * accepted on /api/admin, and the reverse.
 *
 * - On creation, the token gets an `account_type` claim (signed, so it cannot
 *   be altered by the client).
 * - On every JWT authentication, the claim must match the class of the account
 *   loaded by the firewall's user provider; otherwise the token is rejected (401).
 */
final class JwtAccountTypeListener
{
    public const CLAIM = 'account_type';
    public const CUSTOMER = 'customer';
    public const BACK_OFFICE = 'back_office';

    #[AsEventListener(event: Events::JWT_CREATED)]
    public function onJwtCreated(JWTCreatedEvent $event): void
    {
        $accountType = self::accountTypeOf($event->getUser());
        if ($accountType === null) {
            return;
        }

        $payload = $event->getData();
        $payload[self::CLAIM] = $accountType;
        $event->setData($payload);
    }

    /**
     * Runs on every firewall (security events bubble to each firewall
     * dispatcher), after the user provider is set on the badge (2048) and
     * before the user checker (256). Only JWT passports carry a `payload`.
     */
    #[AsEventListener(event: CheckPassportEvent::class, priority: 512)]
    public function onCheckPassport(CheckPassportEvent $event): void
    {
        $passport = $event->getPassport();
        $payload = $passport->getAttribute('payload');
        if (!\is_array($payload)) {
            return;
        }

        $expected = self::accountTypeOf($passport->getUser());
        // Customer tokens issued before this claim existed carry none. Admin
        // tokens never existed without it, so a missing claim can only be a
        // legacy customer token. Remove this tolerance once the last legacy
        // token has expired (token_ttl after deployment).
        $actual = $payload[self::CLAIM] ?? self::CUSTOMER;

        if ($expected === null || $actual !== $expected) {
            throw new InvalidTokenException('Invalid JWT Token');
        }
    }

    private static function accountTypeOf(object $user): ?string
    {
        return match (true) {
            $user instanceof Customer => self::CUSTOMER,
            $user instanceof User => self::BACK_OFFICE,
            default => null,
        };
    }
}
