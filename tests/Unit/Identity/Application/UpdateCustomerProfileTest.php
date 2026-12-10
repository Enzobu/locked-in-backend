<?php

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\AccountToken\AccountEmailThrottle;
use App\Identity\Application\AddressData;
use App\Identity\Application\UpdateCustomerProfile\UpdateCustomerProfile;
use App\Identity\Application\UpdateCustomerProfile\UpdateCustomerProfileCommand;
use App\Identity\Domain\Entity\AccountToken;
use App\Identity\Domain\Entity\Address;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Enum\AccountTokenPurpose;
use App\Identity\Domain\Exception\CustomerAnonymized;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Identity\Domain\Exception\InvalidPassword;
use App\Identity\Domain\Exception\PasswordConfirmationRequired;
use App\Tests\Double\Identity\InMemoryPaymentCustomerProfileSync;

final class UpdateCustomerProfileTest extends AccountSecurityTestCase
{
    private Customer $customer;
    private InMemoryPaymentCustomerProfileSync $paymentProfile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->paymentProfile = new InMemoryPaymentCustomerProfileSync();

        $this->customer = (new Customer())
            ->setEmail('me@test.com')
            ->setPassword('hashed:secret')
            ->setFirstname('First')
            ->setLastname('Last')
            ->setBirthDate(new \DateTimeImmutable('1990-01-01'));
        $this->customers->customers[] = $this->customer;
    }

    private function update(UpdateCustomerProfileCommand $command, ?AccountEmailThrottle $emailThrottle = null): Customer
    {
        $useCase = new UpdateCustomerProfile($this->customers, $this->mailer, $this->tokens, $emailThrottle ?? $this->emailThrottle(), $this->hasher, $this->paymentProfile);

        return $useCase($this->customer, $command);
    }

    public function testUpdatesTheProvidedFields(): void
    {
        $this->update(new UpdateCustomerProfileCommand(
            firstname: 'New',
            lastname: 'Name',
            birthDate: new \DateTimeImmutable('1991-02-03'),
            phone: '+33 6 12 34 56 78',
        ));

        self::assertSame('New', $this->customer->getFirstname());
        self::assertSame('Name', $this->customer->getLastname());
        self::assertEquals(new \DateTimeImmutable('1991-02-03'), $this->customer->getBirthDate());
        self::assertSame('+33612345678', $this->customer->getPhone());
        self::assertSame(1, $this->customers->saveCount);
    }

    public function testLeavesNullFieldsUnchanged(): void
    {
        $address = (new Address())->setStreet('Kept')->setCity('Paris')->setCountry('FR');
        $this->customer->addAddress($address);
        $this->customer->setPhone('+33612345678');

        $this->update(new UpdateCustomerProfileCommand(lastname: 'Only'));

        self::assertSame('First', $this->customer->getFirstname());
        self::assertSame('Only', $this->customer->getLastname());
        self::assertSame('me@test.com', $this->customer->getEmail());
        self::assertSame('+33612345678', $this->customer->getPhone());
        self::assertEquals(new \DateTimeImmutable('1990-01-01'), $this->customer->getBirthDate());
        self::assertSame([$address], $this->customer->getAddresses()->toArray());
    }

    public function testAnEmptyPhoneRemovesTheNumber(): void
    {
        $this->customer->setPhone('+33612345678');

        $this->update(new UpdateCustomerProfileCommand(phone: ''));

        self::assertNull($this->customer->getPhone());
    }

    public function testANewAddressReplacesTheCurrentOnes(): void
    {
        $old = (new Address())->setStreet('Old')->setCity('Paris')->setCountry('FR');
        $this->customer->addAddress($old);

        $this->update(new UpdateCustomerProfileCommand(
            address: new AddressData('New', 'Lyon', 'FR'),
        ));

        self::assertCount(1, $this->customer->getAddresses());
        $new = $this->customer->getPrimaryAddress();
        self::assertNotSame($old, $new);
        self::assertSame('New', $new->getStreet());
        self::assertSame($this->customer, $new->getCustomer());
    }

    public function testKeepingTheSameEmailIsAllowedWithoutPassword(): void
    {
        $this->update(new UpdateCustomerProfileCommand(email: 'ME@test.com ', firstname: 'Other'));

        self::assertSame('me@test.com', $this->customer->getEmail());
        self::assertNull($this->customer->getPendingEmail());
        self::assertSame([], $this->mailer->sent);
    }

    public function testANewEmailIsPendingUntilConfirmed(): void
    {
        $this->update(new UpdateCustomerProfileCommand(email: ' NEW@test.com', currentPassword: 'secret'));

        self::assertSame('me@test.com', $this->customer->getEmail(), 'the login address does not change yet');
        self::assertSame('new@test.com', $this->customer->getPendingEmail());
        self::assertSame(1, $this->customers->saveCount);

        self::assertSame(['confirm_email_change'], $this->mailer->types());
        self::assertSame('new@test.com', $this->mailer->sent[0]['to']);
        $token = $this->tokenRepository->findOneByHash(AccountToken::hash($this->mailer->lastToken()), AccountTokenPurpose::EMAIL_CHANGE);
        self::assertNotNull($token);
        self::assertSame($this->customer, $token->getAccount());
        self::assertSame([], $this->paymentProfile->synced, 'the provider gets the email once it is confirmed');
    }

    public function testSubmittingThePendingEmailAgainSendsANewLink(): void
    {
        $this->update(new UpdateCustomerProfileCommand(email: 'new@test.com', currentPassword: 'secret'));
        $first = $this->mailer->lastToken();

        $this->update(new UpdateCustomerProfileCommand(email: 'new@test.com', currentPassword: 'secret'));

        self::assertSame(['confirm_email_change', 'confirm_email_change'], $this->mailer->types());
        self::assertNull($this->tokenRepository->findOneByHash(AccountToken::hash($first), AccountTokenPurpose::EMAIL_CHANGE), 'only the last link works');
    }

    public function testSubmittingTheCurrentEmailCancelsThePendingChange(): void
    {
        $this->customer->requestEmailChange('new@test.com');

        $this->update(new UpdateCustomerProfileCommand(email: 'me@test.com'));

        self::assertNull($this->customer->getPendingEmail());
        self::assertSame('me@test.com', $this->customer->getEmail());
    }

    public function testAnEmailChangeNeedsTheCurrentPassword(): void
    {
        foreach ([null, ''] as $password) {
            try {
                $this->update(new UpdateCustomerProfileCommand(firstname: 'Changed', email: 'new@test.com', currentPassword: $password));
                self::fail('PasswordConfirmationRequired expected');
            } catch (PasswordConfirmationRequired) {
            }
        }

        $this->assertNothingChanged();
    }

    public function testAWrongPasswordIsRefused(): void
    {
        $this->expectException(InvalidPassword::class);

        try {
            $this->update(new UpdateCustomerProfileCommand(firstname: 'Changed', email: 'new@test.com', currentPassword: 'wrong'));
        } finally {
            $this->assertNothingChanged();
        }
    }

    public function testRejectsAnEmailUsedByAnotherCustomer(): void
    {
        $this->customers->customers[] = (new Customer())->setEmail('taken@test.com');

        $this->expectException(EmailAlreadyInUse::class);

        try {
            $this->update(new UpdateCustomerProfileCommand(firstname: 'Changed', email: 'Taken@test.com', currentPassword: 'secret'));
        } finally {
            $this->assertNothingChanged();
        }
    }

    public function testTheConfirmationEmailsToOneAddressAreCapped(): void
    {
        $throttle = $this->emailThrottle(limit: 1);
        $this->update(new UpdateCustomerProfileCommand(email: 'new@test.com', currentPassword: 'secret'), $throttle);
        $this->update(new UpdateCustomerProfileCommand(email: 'new@test.com', currentPassword: 'secret'), $throttle);

        self::assertSame('new@test.com', $this->customer->getPendingEmail());
        self::assertSame(['confirm_email_change'], $this->mailer->types());
    }

    public function testTheNameAndPhoneAreSentToThePaymentProvider(): void
    {
        $this->update(new UpdateCustomerProfileCommand(firstname: 'New', phone: '0033612345678'));

        self::assertSame([['email' => 'me@test.com', 'firstname' => 'New', 'lastname' => 'Last', 'phone' => '+33612345678']], $this->paymentProfile->synced);
    }

    public function testThePaymentProviderIsNotCalledWhenNothingItKnowsChanged(): void
    {
        $this->update(new UpdateCustomerProfileCommand(firstname: 'First', locale: 'en', birthDate: new \DateTimeImmutable('1991-01-01')));

        self::assertSame([], $this->paymentProfile->synced);
    }

    public function testUpdatesTheLanguageOfTheEmails(): void
    {
        $this->update(new UpdateCustomerProfileCommand(locale: 'it'));

        self::assertSame('it', $this->customer->getLocale());
    }

    public function testAnAnonymizedCustomerCannotBeUpdated(): void
    {
        $this->customer->anonymize(new \DateTimeImmutable());

        $this->expectException(CustomerAnonymized::class);
        $this->update(new UpdateCustomerProfileCommand(firstname: 'Back'));
    }

    private function assertNothingChanged(): void
    {
        self::assertSame('First', $this->customer->getFirstname());
        self::assertSame('me@test.com', $this->customer->getEmail());
        self::assertNull($this->customer->getPendingEmail());
        self::assertSame(0, $this->customers->saveCount);
        self::assertSame([], $this->mailer->sent);
    }
}
