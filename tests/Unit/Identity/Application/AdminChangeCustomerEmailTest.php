<?php

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\AdminChangeCustomerEmail\AdminChangeCustomerEmail;
use App\Identity\Domain\Entity\AccountToken;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Enum\AccountTokenPurpose;
use App\Identity\Domain\Exception\CustomerAnonymized;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Tests\Double\Identity\InMemoryPaymentCustomerProfileSync;

/**
 * Email change made by the back office for a customer (#65, #78).
 */
final class AdminChangeCustomerEmailTest extends AccountSecurityTestCase
{
    private Customer $customer;
    private InMemoryPaymentCustomerProfileSync $paymentProfile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->paymentProfile = new InMemoryPaymentCustomerProfileSync();
        $this->customer = (new Customer())->setEmail('old@test.com')->setFirstname('Ada')->setLastname('Byron');
        $this->customer->markEmailVerified(new \DateTimeImmutable('2026-01-01'));
        $this->customer->requestEmailChange('pending@test.com');
        $this->customers->customers[] = $this->customer;
    }

    private function change(string $email): Customer
    {
        return (new AdminChangeCustomerEmail($this->customers, $this->tokens, $this->mailer, $this->paymentProfile))($this->customer, $email);
    }

    public function testTheNewAddressMustBeVerifiedBeforeTheNextLogin(): void
    {
        $this->change(' NEW@test.com');

        self::assertSame('new@test.com', $this->customer->getEmail());
        self::assertNull($this->customer->getPendingEmail());
        self::assertFalse($this->customer->isEmailVerified());
        self::assertSame(2, $this->customer->getSessionVersion());
        self::assertSame(['email_changed', 'verify_email'], $this->mailer->types());
        self::assertSame(['old@test.com', 'new@test.com'], array_column($this->mailer->sent, 'to'));
        self::assertNotNull($this->tokenRepository->findOneByHash(AccountToken::hash($this->mailer->lastToken()), AccountTokenPurpose::EMAIL_VERIFICATION));
        self::assertSame('new@test.com', $this->paymentProfile->synced[0]['email']);
    }

    public function testTheSameEmailChangesNothing(): void
    {
        $this->change('OLD@test.com');

        self::assertTrue($this->customer->isEmailVerified());
        self::assertSame(0, $this->customers->saveCount);
        self::assertSame([], $this->mailer->sent);
    }

    public function testAnEmailOfAnotherAccountIsRefused(): void
    {
        $this->customers->customers[] = (new Customer())->setEmail('taken@test.com');

        $this->expectException(EmailAlreadyInUse::class);

        try {
            $this->change('taken@test.com');
        } finally {
            self::assertSame('old@test.com', $this->customer->getEmail());
            self::assertTrue($this->customer->isEmailVerified());
        }
    }

    public function testAnAnonymizedCustomerIsRefused(): void
    {
        $this->customer->anonymize(new \DateTimeImmutable());

        $this->expectException(CustomerAnonymized::class);
        $this->change('back@test.com');
    }
}
