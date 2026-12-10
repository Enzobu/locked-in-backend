<?php

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\AddressData;
use App\Identity\Application\RegisterCustomer\RegisterCustomer;
use App\Identity\Application\RegisterCustomer\RegisterCustomerCommand;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

final class RegisterCustomerTest extends TestCase
{
    private InMemoryCustomerRepository $customers;
    private RegisterCustomer $registerCustomer;

    protected function setUp(): void
    {
        $this->customers = new InMemoryCustomerRepository();
        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('hashPassword')->willReturnCallback(
            static fn (PasswordAuthenticatedUserInterface $user, string $plain): string => 'hashed:'.$plain,
        );

        $this->registerCustomer = new RegisterCustomer($this->customers, $hasher);
    }

    private function command(string $email = ' New@Test.com ', ?AddressData $address = null): RegisterCustomerCommand
    {
        return new RegisterCustomerCommand(
            email: $email,
            plainPassword: 'password123',
            firstname: 'New',
            lastname: 'Customer',
            birthDate: new \DateTimeImmutable('1990-01-01'),
            address: $address,
        );
    }

    public function testRegistersACustomerWithAHashedPassword(): void
    {
        $customer = ($this->registerCustomer)($this->command());

        self::assertSame([$customer], $this->customers->customers);
        self::assertSame('new@test.com', $customer->getEmail());
        self::assertSame('New', $customer->getFirstname());
        self::assertSame('Customer', $customer->getLastname());
        self::assertEquals(new \DateTimeImmutable('1990-01-01'), $customer->getBirthDate());
        self::assertSame('hashed:password123', $customer->getPassword());
        self::assertSame(['ROLE_CUSTOMER'], $customer->getRoles());
        self::assertCount(0, $customer->getAddresses());
    }

    public function testCreatesTheEmbeddedAddressForTheCustomer(): void
    {
        $customer = ($this->registerCustomer)($this->command(address: new AddressData('Rue de la Paix', 'Paris', 'FR', '12', 'Bat A')));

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

    public function testRejectsAnEmailAlreadyInUseWhateverItsCase(): void
    {
        $this->customers->customers[] = (new Customer())->setEmail('new@test.com');

        try {
            ($this->registerCustomer)($this->command('NEW@test.com'));
            self::fail('EmailAlreadyInUse expected');
        } catch (EmailAlreadyInUse $e) {
            self::assertSame('new@test.com', $e->email);
        }

        self::assertSame(0, $this->customers->saveCount);
    }
}
