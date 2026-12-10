<?php

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Domain\Entity\AccountToken;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Enum\AccountTokenPurpose;
use App\Identity\Domain\Exception\InvalidAccountToken;

final class AccountTokensTest extends AccountSecurityTestCase
{
    public function testOnlyTheHashIsStored(): void
    {
        $customer = (new Customer())->setEmail('c@test.com');
        $token = $this->tokens->issue($customer, AccountTokenPurpose::PASSWORD_RESET);

        self::assertGreaterThanOrEqual(43, \strlen($token));
        self::assertCount(1, $this->tokenRepository->tokens);
        $stored = $this->tokenRepository->tokens[0];
        self::assertSame(hash('sha256', $token), $stored->getTokenHash());
        self::assertNotSame($token, $stored->getTokenHash());
        self::assertEquals($this->clock->now()->modify('+1 hour'), $stored->getExpiresAt());
    }

    public function testATokenWorksOnce(): void
    {
        $user = (new User())->setEmail('u@test.com');
        $token = $this->tokens->issue($user, AccountTokenPurpose::PASSWORD_RESET);

        self::assertSame($user, $this->tokens->redeem($token, AccountTokenPurpose::PASSWORD_RESET));

        $this->expectException(InvalidAccountToken::class);
        $this->tokens->redeem($token, AccountTokenPurpose::PASSWORD_RESET);
    }

    public function testATokenOnlyWorksForItsPurpose(): void
    {
        $token = $this->tokens->issue((new Customer())->setEmail('c@test.com'), AccountTokenPurpose::EMAIL_VERIFICATION);

        $this->expectException(InvalidAccountToken::class);
        $this->tokens->redeem($token, AccountTokenPurpose::PASSWORD_RESET);
    }

    public function testAnExpiredTokenIsRefused(): void
    {
        $customer = (new Customer())->setEmail('c@test.com');
        $reset = $this->tokens->issue($customer, AccountTokenPurpose::PASSWORD_RESET);
        $verification = $this->tokens->issue($customer, AccountTokenPurpose::EMAIL_VERIFICATION);

        $this->clock->sleep(3600);
        try {
            $this->tokens->redeem($reset, AccountTokenPurpose::PASSWORD_RESET);
            self::fail('A reset link is valid 1 hour.');
        } catch (InvalidAccountToken) {
        }

        $this->clock->sleep(2 * 86400 - 3600 - 1);
        self::assertSame($customer, $this->tokens->redeem($verification, AccountTokenPurpose::EMAIL_VERIFICATION), 'a confirmation link is valid 48 hours');
    }

    public function testANewTokenReplacesThePreviousOne(): void
    {
        $customer = (new Customer())->setEmail('c@test.com');
        $first = $this->tokens->issue($customer, AccountTokenPurpose::PASSWORD_RESET);
        $verification = $this->tokens->issue($customer, AccountTokenPurpose::EMAIL_VERIFICATION);
        $second = $this->tokens->issue($customer, AccountTokenPurpose::PASSWORD_RESET);

        self::assertSame($customer, $this->tokens->redeem($second, AccountTokenPurpose::PASSWORD_RESET));
        self::assertSame($customer, $this->tokens->redeem($verification, AccountTokenPurpose::EMAIL_VERIFICATION), 'other purposes are kept');

        $this->expectException(InvalidAccountToken::class);
        $this->tokens->redeem($first, AccountTokenPurpose::PASSWORD_RESET);
    }

    public function testAnUnknownTokenIsRefused(): void
    {
        $this->expectException(InvalidAccountToken::class);
        $this->tokens->redeem('unknown', AccountTokenPurpose::PASSWORD_RESET);
    }

    public function testATokenBelongsToOneAccount(): void
    {
        $customer = (new Customer())->setEmail('c@test.com');
        $token = new AccountToken($customer, AccountTokenPurpose::PASSWORD_RESET, 'hash', $this->clock->now());

        self::assertSame($customer, $token->getAccount());
        self::assertFalse($token->isExpired($this->clock->now()));
    }
}
