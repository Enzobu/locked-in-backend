<?php

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\AccountToken\AccountEmailThrottle;
use App\Identity\Application\AddressData;
use App\Identity\Application\RegisterCustomer\RegisterCustomer;
use App\Identity\Application\RegisterCustomer\RegisterCustomerCommand;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\LegalAcceptance;
use App\Identity\Domain\Enum\AccountTokenPurpose;
use App\Identity\Domain\Exception\InvalidLegalAcceptance;
use App\Tests\Double\Identity\InMemoryLegalAcceptanceRepository;
use App\Tests\Double\Identity\LegalFixtures;

final class RegisterCustomerTest extends AccountSecurityTestCase
{
    private ?AccountEmailThrottle $throttle = null;
    private ?InMemoryLegalAcceptanceRepository $acceptances = null;

    private function register(RegisterCustomerCommand $command): void
    {
        $this->throttle ??= $this->emailThrottle();
        $this->acceptances ??= new InMemoryLegalAcceptanceRepository();
        (new RegisterCustomer($this->customers, $this->hasher, $this->tokens, $this->mailer, $this->throttle, LegalFixtures::terms($this->acceptances)))($command);
    }

    /**
     * @param array<string, string> $acceptedLegalVersions
     */
    private function command(string $email = ' New@Test.com ', ?AddressData $address = null, ?\DateTimeImmutable $birthDate = null, string $locale = 'fr', array $acceptedLegalVersions = LegalFixtures::CURRENT_VERSIONS): RegisterCustomerCommand
    {
        return new RegisterCustomerCommand(
            email: $email,
            plainPassword: 'password123',
            firstname: 'New',
            lastname: 'Customer',
            birthDate: $birthDate,
            address: $address,
            locale: $locale,
            acceptedLegalVersions: $acceptedLegalVersions,
        );
    }

    /**
     * #92: the acceptance of every legal document is recorded with the account.
     */
    public function testTheAcceptedLegalVersionsAreRecorded(): void
    {
        $this->register($this->command());

        $customer = $this->customers->customers[0];
        $accepted = $this->acceptances?->findByCustomer($customer) ?? [];
        self::assertSame(
            ['terms_of_service' => 'v1', 'terms_of_sale' => 'v1', 'privacy_policy' => 'v1'],
            array_combine(
                array_map(static fn (LegalAcceptance $acceptance): string => $acceptance->getDocument()->value, $accepted),
                array_map(static fn (LegalAcceptance $acceptance): string => $acceptance->getVersion(), $accepted),
            ),
        );
    }

    public function testAnOutdatedOrMissingVersionCreatesNothing(): void
    {
        foreach ([['terms_of_service' => 'v1', 'terms_of_sale' => 'v0', 'privacy_policy' => 'v1'], ['terms_of_service' => 'v1']] as $versions) {
            try {
                $this->register($this->command(acceptedLegalVersions: $versions));
                self::fail('Registration needs the current version of every document.');
            } catch (InvalidLegalAcceptance $e) {
                self::assertSame(LegalFixtures::CURRENT_VERSIONS, $e->expectedVersions);
            }
        }

        self::assertCount(0, $this->customers->customers);
        self::assertSame([], $this->mailer->sent);
    }

    public function testCreatesAnUnverifiedAccountAndSendsTheConfirmationLink(): void
    {
        $this->register($this->command(birthDate: new \DateTimeImmutable('1990-01-01'), locale: 'de'));

        self::assertCount(1, $this->customers->customers);
        $customer = $this->customers->customers[0];
        self::assertSame('new@test.com', $customer->getEmail());
        self::assertSame('New', $customer->getFirstname());
        self::assertSame('Customer', $customer->getLastname());
        self::assertEquals(new \DateTimeImmutable('1990-01-01'), $customer->getBirthDate());
        self::assertSame('hashed:password123', $customer->getPassword());
        self::assertSame(['ROLE_CUSTOMER'], $customer->getRoles());
        self::assertSame('de', $customer->getLocale());
        self::assertFalse($customer->isEmailVerified());
        self::assertCount(0, $customer->getAddresses());

        self::assertSame(['verify_email'], $this->mailer->types());
        self::assertSame('new@test.com', $this->mailer->sent[0]['to']);
        self::assertSame($customer, $this->tokens->redeem($this->mailer->lastToken(), AccountTokenPurpose::EMAIL_VERIFICATION));
    }

    public function testTheBirthDateIsOptional(): void
    {
        $this->register($this->command());

        self::assertNull($this->customers->customers[0]->getBirthDate());
    }

    public function testCreatesTheEmbeddedAddressForTheCustomer(): void
    {
        $this->register($this->command(address: new AddressData('Rue de la Paix', 'Paris', 'FR', '12', 'Bat A')));

        $customer = $this->customers->customers[0];
        $address = $customer->getPrimaryAddress();
        self::assertNotNull($address);
        self::assertNull($address->getId(), 'a new address is created');
        self::assertSame($customer, $address->getCustomer());
        self::assertSame('12', $address->getNumber());
        self::assertSame('Rue de la Paix', $address->getStreet());
        self::assertSame('Paris', $address->getCity());
        self::assertSame('FR', $address->getCountry());
        self::assertSame('Bat A', $address->getComplement());
    }

    /**
     * #62: an existing address is neither revealed nor changed; its owner is
     * told by email, with a link to choose a new password.
     */
    public function testAnExistingAddressIsNotOverwrittenAndItsOwnerIsNotified(): void
    {
        $existing = (new Customer())->setEmail('new@test.com')->setFirstname('Owner')->setPassword('hashed:owner-password');
        $this->customers->customers[] = $existing;

        $this->register($this->command('NEW@test.com', new AddressData('Rue', 'Paris', 'FR')));

        self::assertSame([$existing], $this->customers->customers);
        self::assertSame(0, $this->customers->saveCount);
        self::assertSame('Owner', $existing->getFirstname());
        self::assertSame('hashed:owner-password', $existing->getPassword());
        self::assertCount(0, $existing->getAddresses());

        self::assertSame(['account_exists'], $this->mailer->types());
        self::assertSame($existing, $this->tokens->redeem($this->mailer->lastToken(), AccountTokenPurpose::PASSWORD_RESET));
    }

    /**
     * Someone who pre-registered an address with their own password cannot
     * get it overwritten: the real owner receives a reset link instead.
     */
    public function testAnUnverifiedAccountIsNotOverwrittenEither(): void
    {
        $this->register($this->command());
        $this->register(new RegisterCustomerCommand('new@test.com', 'other-password', 'Other', 'Person', acceptedLegalVersions: LegalFixtures::CURRENT_VERSIONS));

        self::assertCount(1, $this->customers->customers);
        self::assertSame('hashed:password123', $this->customers->customers[0]->getPassword());
        self::assertSame(['verify_email', 'account_exists'], $this->mailer->types());
    }

    public function testADeactivatedAccountReceivesNothing(): void
    {
        $this->customers->customers[] = (new Customer())->setEmail('new@test.com')->softDelete();

        $this->register($this->command());

        self::assertSame([], $this->mailer->sent);
    }

    public function testEmailsToOneAddressAreCapped(): void
    {
        $this->throttle = $this->emailThrottle(limit: 1);

        $this->register($this->command());
        $this->register($this->command());

        self::assertSame(['verify_email'], $this->mailer->types(), 'the second email is not sent');
    }
}
