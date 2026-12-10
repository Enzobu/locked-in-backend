<?php

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\AddressData;
use App\Identity\Application\UpdateCustomerProfile\UpdateCustomerProfile;
use App\Identity\Application\UpdateCustomerProfile\UpdateCustomerProfileCommand;
use App\Identity\Domain\Entity\Address;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Tests\Double\Identity\InMemoryAccountMailer;
use PHPUnit\Framework\TestCase;

final class UpdateCustomerProfileTest extends TestCase
{
    private InMemoryCustomerRepository $customers;
    private UpdateCustomerProfile $updateProfile;
    private Customer $customer;
    private InMemoryAccountMailer $mailer;

    protected function setUp(): void
    {
        $this->customers = new InMemoryCustomerRepository();
        $this->mailer = new InMemoryAccountMailer();
        $this->updateProfile = new UpdateCustomerProfile($this->customers, $this->mailer);

        $this->customer = (new Customer())
            ->setEmail('me@test.com')
            ->setFirstname('First')
            ->setLastname('Last')
            ->setBirthDate(new \DateTimeImmutable('1990-01-01'));
        $this->customers->customers[] = $this->customer;
    }

    public function testUpdatesTheProvidedFields(): void
    {
        ($this->updateProfile)($this->customer, new UpdateCustomerProfileCommand(
            firstname: 'New',
            lastname: 'Name',
            email: ' NEW@test.com',
            birthDate: new \DateTimeImmutable('1991-02-03'),
        ));

        self::assertSame('New', $this->customer->getFirstname());
        self::assertSame('Name', $this->customer->getLastname());
        self::assertSame('new@test.com', $this->customer->getEmail());
        self::assertEquals(new \DateTimeImmutable('1991-02-03'), $this->customer->getBirthDate());
        self::assertSame(1, $this->customers->saveCount);
    }

    public function testLeavesNullFieldsUnchanged(): void
    {
        $address = (new Address())->setStreet('Kept')->setCity('Paris')->setCountry('FR');
        $this->customer->addAddress($address);

        ($this->updateProfile)($this->customer, new UpdateCustomerProfileCommand(lastname: 'Only'));

        self::assertSame('First', $this->customer->getFirstname());
        self::assertSame('Only', $this->customer->getLastname());
        self::assertSame('me@test.com', $this->customer->getEmail());
        self::assertEquals(new \DateTimeImmutable('1990-01-01'), $this->customer->getBirthDate());
        self::assertSame([$address], $this->customer->getAddresses()->toArray());
    }

    public function testANewAddressReplacesTheCurrentOnes(): void
    {
        $old = (new Address())->setStreet('Old')->setCity('Paris')->setCountry('FR');
        $this->customer->addAddress($old);

        ($this->updateProfile)($this->customer, new UpdateCustomerProfileCommand(
            address: new AddressData('New', 'Lyon', 'FR'),
        ));

        self::assertCount(1, $this->customer->getAddresses());
        $new = $this->customer->getPrimaryAddress();
        self::assertNotSame($old, $new);
        self::assertSame('New', $new->getStreet());
        self::assertSame($this->customer, $new->getCustomer());
    }

    public function testKeepingTheSameEmailIsAllowed(): void
    {
        ($this->updateProfile)($this->customer, new UpdateCustomerProfileCommand(email: 'ME@test.com '));

        self::assertSame('me@test.com', $this->customer->getEmail());
    }

    public function testRejectsAnEmailUsedByAnotherCustomer(): void
    {
        $this->customers->customers[] = (new Customer())->setEmail('taken@test.com');

        $this->expectException(EmailAlreadyInUse::class);

        try {
            ($this->updateProfile)($this->customer, new UpdateCustomerProfileCommand(email: 'Taken@test.com'));
        } finally {
            self::assertSame('me@test.com', $this->customer->getEmail(), 'email is not changed');
            self::assertSame(0, $this->customers->saveCount);
        }
    }

    public function testAnEmailChangeIsNotifiedToThePreviousAddress(): void
    {
        ($this->updateProfile)($this->customer, new UpdateCustomerProfileCommand(email: 'new@test.com'));

        self::assertSame('new@test.com', $this->customer->getEmail());
        self::assertSame([['type' => 'email_changed', 'to' => 'me@test.com', 'token' => null]], $this->mailer->sent);
    }

    public function testNoNotificationWithoutEmailChange(): void
    {
        ($this->updateProfile)($this->customer, new UpdateCustomerProfileCommand(email: ' ME@test.com', firstname: 'Other'));

        self::assertSame([], $this->mailer->sent);
    }

    public function testUpdatesTheLanguageOfTheEmails(): void
    {
        ($this->updateProfile)($this->customer, new UpdateCustomerProfileCommand(locale: 'it'));

        self::assertSame('it', $this->customer->getLocale());
    }
}
