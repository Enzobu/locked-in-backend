<?php

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\ResendEmailVerification\ResendEmailVerification;
use App\Identity\Application\VerifyCustomerEmail\VerifyCustomerEmail;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Enum\AccountTokenPurpose;
use App\Identity\Domain\Exception\InvalidAccountToken;

/**
 * Confirmation of the address of a new account (#62).
 */
final class EmailVerificationTest extends AccountSecurityTestCase
{
    private function verify(string $token): Customer
    {
        return (new VerifyCustomerEmail($this->tokens, $this->customers, $this->clock))($token);
    }

    private function resend(string $email): void
    {
        (new ResendEmailVerification($this->customers, $this->tokens, $this->mailer, $this->emailThrottle()))($email);
    }

    public function testTheLinkVerifiesTheAddress(): void
    {
        $customer = (new Customer())->setEmail('c@test.com');
        $this->customers->customers[] = $customer;
        $token = $this->tokens->issue($customer, AccountTokenPurpose::EMAIL_VERIFICATION);

        self::assertSame($customer, $this->verify($token));
        self::assertEquals($this->clock->now(), $customer->getEmailVerifiedAt());
        self::assertSame(1, $this->customers->saveCount);

        $this->expectException(InvalidAccountToken::class);
        $this->verify($token);
    }

    public function testADeactivatedAccountCannotBeVerified(): void
    {
        $customer = (new Customer())->setEmail('c@test.com')->softDelete();
        $token = $this->tokens->issue($customer, AccountTokenPurpose::EMAIL_VERIFICATION);

        $this->expectException(InvalidAccountToken::class);
        $this->verify($token);
    }

    public function testANewLinkIsSentToAnUnverifiedAccountOnly(): void
    {
        $pending = (new Customer())->setEmail('pending@test.com');
        $this->customers->customers[] = $pending;
        $this->customers->customers[] = (new Customer())->setEmail('verified@test.com')->markEmailVerified($this->clock->now());
        $first = $this->tokens->issue($pending, AccountTokenPurpose::EMAIL_VERIFICATION);

        $this->resend('verified@test.com');
        $this->resend('nobody@test.com');
        self::assertSame([], $this->mailer->sent);

        $this->resend('Pending@test.com');
        self::assertSame(['verify_email'], $this->mailer->types());
        self::assertSame($pending, $this->verify($this->mailer->lastToken()));

        $this->expectException(InvalidAccountToken::class);
        $this->verify($first);
    }
}
