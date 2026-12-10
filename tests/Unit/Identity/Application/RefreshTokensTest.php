<?php

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\RefreshToken\RefreshTokens;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Enum\AccountType;
use App\Identity\Domain\Exception\InvalidRefreshToken;
use App\Tests\Double\Identity\InMemoryRefreshTokenRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Refresh tokens (#67).
 */
final class RefreshTokensTest extends TestCase
{
    private InMemoryRefreshTokenRepository $repository;
    private MockClock $clock;
    private RefreshTokens $tokens;
    private Customer $customer;

    protected function setUp(): void
    {
        $this->repository = new InMemoryRefreshTokenRepository();
        $this->clock = new MockClock('2026-12-10 10:00:00');
        $this->tokens = new RefreshTokens($this->repository, $this->clock);
        $this->customer = (new Customer())->setEmail('c@test.com')->markEmailVerified($this->clock->now());
    }

    private function assertRefused(string $token, AccountType $type = AccountType::CUSTOMER): void
    {
        try {
            $this->tokens->rotate($token, $type);
            self::fail('InvalidRefreshToken expected');
        } catch (InvalidRefreshToken) {
            $this->addToAssertionCount(1);
        }
    }

    public function testATokenIsRotatedAtEachUse(): void
    {
        $first = $this->tokens->issue($this->customer);
        self::assertSame(hash('sha256', $first), $this->repository->tokens[0]->getTokenHash(), 'only the hash is stored');

        [$account, $second] = $this->tokens->rotate($first, AccountType::CUSTOMER);

        self::assertSame($this->customer, $account);
        self::assertNotSame($first, $second);
        self::assertCount(1, $this->repository->tokens);
        $this->assertRefused($first);
        self::assertSame($this->customer, $this->tokens->rotate($second, AccountType::CUSTOMER)[0]);
    }

    public function testATokenExpiresAfter30Days(): void
    {
        $token = $this->tokens->issue($this->customer);
        $this->clock->sleep(30 * 86400);

        $this->assertRefused($token);
    }

    public function testAPasswordChangeRevokesEveryToken(): void
    {
        $phone = $this->tokens->issue($this->customer);
        $tablet = $this->tokens->issue($this->customer);

        $this->customer->revokeSessions();

        $this->assertRefused($phone);
        $this->assertRefused($tablet);
    }

    public function testADeactivatedOrUnverifiedAccountCannotRefresh(): void
    {
        $token = $this->tokens->issue($this->customer);
        $this->customer->softDelete();
        $this->assertRefused($token);

        $pending = (new Customer())->setEmail('p@test.com');
        $this->assertRefused($this->tokens->issue($pending));
    }

    public function testATokenOnlyWorksForItsKindOfAccount(): void
    {
        $user = (new User())->setEmail('c@test.com');
        $token = $this->tokens->issue($user);

        $this->assertRefused($token, AccountType::CUSTOMER);
        // Not consumed by the refused attempt on the wrong API.
        self::assertSame($user, $this->tokens->rotate($token, AccountType::BACK_OFFICE)[0]);
    }

    public function testLogoutRevokesTheToken(): void
    {
        $token = $this->tokens->issue($this->customer);
        $this->tokens->revoke($token);
        $this->tokens->revoke('unknown');

        $this->assertRefused($token);
    }
}
