<?php

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\AccountToken\AccountEmailThrottle;
use App\Identity\Application\AccountToken\AccountTokens;
use App\Tests\Double\Identity\InMemoryAccountMailer;
use App\Tests\Double\Identity\InMemoryAccountTokenRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

/**
 * Shared doubles of the account security use cases: in-memory repositories,
 * recording mailer, mock clock, fake password hasher ("hashed:<plain>").
 */
abstract class AccountSecurityTestCase extends TestCase
{
    protected InMemoryCustomerRepository $customers;
    protected InMemoryUserRepository $users;
    protected InMemoryAccountTokenRepository $tokenRepository;
    protected InMemoryAccountMailer $mailer;
    protected MockClock $clock;
    protected AccountTokens $tokens;
    protected UserPasswordHasherInterface $hasher;

    protected function setUp(): void
    {
        $this->customers = new InMemoryCustomerRepository();
        $this->users = new InMemoryUserRepository();
        $this->tokenRepository = new InMemoryAccountTokenRepository();
        $this->mailer = new InMemoryAccountMailer();
        $this->clock = new MockClock('2026-12-10 10:00:00');
        $this->tokens = new AccountTokens($this->tokenRepository, $this->clock);

        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('hashPassword')->willReturnCallback(
            static fn (PasswordAuthenticatedUserInterface $user, string $plain): string => 'hashed:'.$plain,
        );
        $hasher->method('isPasswordValid')->willReturnCallback(
            static fn (PasswordAuthenticatedUserInterface $user, string $plain): bool => $user->getPassword() === 'hashed:'.$plain,
        );
        $this->hasher = $hasher;
    }

    protected function emailThrottle(int $limit = 100): AccountEmailThrottle
    {
        return new AccountEmailThrottle(new RateLimiterFactory(
            ['id' => 'account_email_address', 'policy' => 'fixed_window', 'limit' => $limit, 'interval' => '1 hour'],
            new InMemoryStorage(),
        ));
    }
}
