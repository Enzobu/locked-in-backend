<?php

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\AccountToken\AccountEmailThrottle;
use App\Identity\Application\RequestPasswordReset\RequestPasswordReset;
use App\Identity\Application\ResetPassword\ResetPassword;
use App\Identity\Application\ResetPassword\ResetPasswordCommand;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Enum\AccountType;
use App\Identity\Domain\Exception\InvalidAccountToken;

/**
 * Forgotten password and reset (#63).
 */
final class PasswordResetTest extends AccountSecurityTestCase
{
    private ?AccountEmailThrottle $throttle = null;

    private function request(string $email, AccountType $type = AccountType::CUSTOMER): void
    {
        $this->throttle ??= $this->emailThrottle();
        (new RequestPasswordReset($this->customers, $this->users, $this->tokens, $this->mailer, $this->throttle))($email, $type);
    }

    private function reset(string $token, AccountType $type = AccountType::CUSTOMER): Customer|User
    {
        return (new ResetPassword($this->tokens, $this->customers, $this->users, $this->hasher, $this->mailer, $this->clock))(
            new ResetPasswordCommand($token, 'new-password', $type),
        );
    }

    public function testACustomerResetsItsPassword(): void
    {
        $customer = (new Customer())->setEmail('c@test.com')->setPassword('hashed:old');
        $this->customers->customers[] = $customer;

        $this->request(' C@Test.com');
        self::assertSame(['password_reset'], $this->mailer->types());
        self::assertSame('c@test.com', $this->mailer->sent[0]['to']);

        $this->reset($this->mailer->lastToken());

        self::assertSame('hashed:new-password', $customer->getPassword());
        self::assertSame(2, $customer->getSessionVersion(), 'the sessions are revoked');
        self::assertTrue($customer->isEmailVerified(), 'the link proves the address');
        self::assertSame(1, $this->customers->saveCount);
        self::assertSame(['password_reset', 'password_changed'], $this->mailer->types());
    }

    public function testABackOfficeUserResetsItsPassword(): void
    {
        $user = (new User())->setEmail('u@test.com')->setPassword('hashed:old');
        $this->users->users[] = $user;

        $this->request('u@test.com', AccountType::BACK_OFFICE);
        $this->reset($this->mailer->lastToken(), AccountType::BACK_OFFICE);

        self::assertSame('hashed:new-password', $user->getPassword());
        self::assertSame(2, $user->getSessionVersion());
        self::assertSame(['password_reset', 'password_changed'], $this->mailer->types());
    }

    public function testATokenOfOneKindOfAccountIsRefusedOnTheOther(): void
    {
        $this->users->users[] = (new User())->setEmail('u@test.com')->setPassword('hashed:old');
        $this->request('u@test.com', AccountType::BACK_OFFICE);

        $this->expectException(InvalidAccountToken::class);
        $this->reset($this->mailer->lastToken(), AccountType::CUSTOMER);
    }

    public function testTheResetLinkWorksOnce(): void
    {
        $this->customers->customers[] = (new Customer())->setEmail('c@test.com')->setPassword('hashed:old');
        $this->request('c@test.com');
        $token = $this->mailer->lastToken();
        $this->reset($token);

        $this->expectException(InvalidAccountToken::class);
        $this->reset($token);
    }

    public function testUnknownAndDeactivatedAccountsReceiveNothing(): void
    {
        $this->customers->customers[] = (new Customer())->setEmail('off@test.com')->softDelete();
        $this->customers->customers[] = (new Customer())->setEmail('c@test.com');

        $this->request('nobody@test.com');
        $this->request('off@test.com');
        $this->request('c@test.com', AccountType::BACK_OFFICE);

        self::assertSame([], $this->mailer->sent);
    }

    public function testEmailsToOneAddressAreCapped(): void
    {
        $this->customers->customers[] = (new Customer())->setEmail('c@test.com');

        $this->users->users[] = (new User())->setEmail('c@test.com');
        $this->throttle = $this->emailThrottle(limit: 1);

        $this->request('c@test.com');
        $this->request('c@test.com');
        $this->request('c@test.com', AccountType::BACK_OFFICE);

        self::assertSame(['password_reset', 'password_reset'], $this->mailer->types(), 'one per address and kind of account');
    }

    public function testAnAccountDeactivatedAfterTheRequestCannotBeReset(): void
    {
        $customer = (new Customer())->setEmail('c@test.com')->setPassword('hashed:old');
        $this->customers->customers[] = $customer;
        $this->request('c@test.com');
        $customer->softDelete();

        try {
            $this->reset($this->mailer->lastToken());
            self::fail('InvalidAccountToken expected');
        } catch (InvalidAccountToken) {
        }
        self::assertSame('hashed:old', $customer->getPassword());
    }
}
