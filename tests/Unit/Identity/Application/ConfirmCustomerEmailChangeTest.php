<?php

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\ConfirmCustomerEmailChange\ConfirmCustomerEmailChange;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Enum\AccountTokenPurpose;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Identity\Domain\Exception\InvalidAccountToken;
use App\Tests\Double\Identity\InMemoryPaymentCustomerProfileSync;

/**
 * Second step of an email change (#65, #78): the link sent to the new address.
 */
final class ConfirmCustomerEmailChangeTest extends AccountSecurityTestCase
{
    private Customer $customer;
    private InMemoryPaymentCustomerProfileSync $paymentProfile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->paymentProfile = new InMemoryPaymentCustomerProfileSync();
        $this->customer = (new Customer())->setEmail('old@test.com')->setFirstname('Ada')->setLastname('Byron');
        $this->customer->markEmailVerified(new \DateTimeImmutable('2026-01-01'));
        $this->customer->requestEmailChange('new@test.com');
        $this->customers->customers[] = $this->customer;
    }

    private function confirm(string $token, ?Customer $caller = null): Customer
    {
        $useCase = new ConfirmCustomerEmailChange($this->tokens, $this->customers, $this->mailer, $this->paymentProfile, $this->clock);

        return $useCase($caller ?? $this->customer, $token);
    }

    public function testAppliesThePendingEmailAndRevokesTheSessions(): void
    {
        $token = $this->tokens->issue($this->customer, AccountTokenPurpose::EMAIL_CHANGE);

        $this->confirm($token);

        self::assertSame('new@test.com', $this->customer->getEmail());
        self::assertNull($this->customer->getPendingEmail());
        self::assertSame(2, $this->customer->getSessionVersion(), 'the previous JWTs and refresh tokens stop working');
        self::assertTrue($this->customer->isEmailVerified());
        self::assertSame(1, $this->customers->saveCount);
        self::assertSame([['type' => 'email_changed', 'to' => 'old@test.com', 'token' => null]], $this->mailer->sent);
        self::assertSame([['email' => 'new@test.com', 'firstname' => 'Ada', 'lastname' => 'Byron', 'phone' => null]], $this->paymentProfile->synced);
    }

    public function testALinkWorksOnlyOnce(): void
    {
        $token = $this->tokens->issue($this->customer, AccountTokenPurpose::EMAIL_CHANGE);
        $this->confirm($token);

        $this->expectException(InvalidAccountToken::class);
        $this->confirm($token);
    }

    public function testAnExpiredLinkIsRefused(): void
    {
        $token = $this->tokens->issue($this->customer, AccountTokenPurpose::EMAIL_CHANGE);
        $this->clock->modify('+25 hours');

        $this->expectException(InvalidAccountToken::class);

        try {
            $this->confirm($token);
        } finally {
            self::assertSame('old@test.com', $this->customer->getEmail());
        }
    }

    public function testAnotherPurposeOrAnotherCustomerIsRefused(): void
    {
        $other = (new Customer())->setEmail('other@test.com');
        $other->requestEmailChange('other-new@test.com');
        $cases = [
            'verification link' => [$this->tokens->issue($this->customer, AccountTokenPurpose::EMAIL_VERIFICATION), $this->customer],
            "another customer's link" => [$this->tokens->issue($other, AccountTokenPurpose::EMAIL_CHANGE), $this->customer],
        ];

        foreach ($cases as $label => [$token, $caller]) {
            try {
                $this->confirm($token, $caller);
                self::fail($label.': InvalidAccountToken expected');
            } catch (InvalidAccountToken) {
            }
        }

        self::assertSame('old@test.com', $this->customer->getEmail());
        self::assertSame('other@test.com', $other->getEmail());
        self::assertSame([], $this->mailer->sent);
    }

    public function testACancelledChangeCannotBeConfirmed(): void
    {
        $token = $this->tokens->issue($this->customer, AccountTokenPurpose::EMAIL_CHANGE);
        $this->customer->cancelEmailChange();

        $this->expectException(InvalidAccountToken::class);

        try {
            $this->confirm($token);
        } finally {
            self::assertSame('old@test.com', $this->customer->getEmail());
        }
    }

    public function testAnAddressTakenInTheMeantimeCancelsTheChange(): void
    {
        $token = $this->tokens->issue($this->customer, AccountTokenPurpose::EMAIL_CHANGE);
        $this->customers->customers[] = (new Customer())->setEmail('new@test.com');

        $this->expectException(EmailAlreadyInUse::class);

        try {
            $this->confirm($token);
        } finally {
            self::assertSame('old@test.com', $this->customer->getEmail());
            self::assertNull($this->customer->getPendingEmail());
            self::assertSame(1, $this->customer->getSessionVersion());
            self::assertSame([], $this->mailer->sent);
            self::assertSame([], $this->paymentProfile->synced);
        }
    }
}
