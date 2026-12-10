<?php

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\AnonymizeCustomer\AnonymizeCustomer;
use App\Identity\Application\DeleteCustomerAccount\DeleteCustomerAccount;
use App\Identity\Application\DeleteCustomerAccount\DeleteCustomerAccountCommand;
use App\Identity\Domain\Exception\InvalidPassword;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Double\InMemoryReservationRepository;
use App\Tests\Double\Notification\InMemoryPushDeviceRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

final class DeleteCustomerAccountTest extends TestCase
{
    use BookingFixtures;

    private InMemoryCustomerRepository $customers;
    private DeleteCustomerAccount $deleteAccount;

    protected function setUp(): void
    {
        $this->customers = new InMemoryCustomerRepository();
        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('isPasswordValid')->willReturnCallback(
            static fn (PasswordAuthenticatedUserInterface $user, string $plain): bool => $user->getPassword() === 'hashed:'.$plain,
        );

        $this->deleteAccount = new DeleteCustomerAccount(
            $hasher,
            new AnonymizeCustomer($this->customers, new InMemoryReservationRepository(), new InMemoryPaymentGateway(), new InMemoryPushDeviceRepository()),
        );
    }

    public function testRightPasswordDeletesTheAccount(): void
    {
        $customer = $this->customer()->setPassword('hashed:secret');

        ($this->deleteAccount)($customer, new DeleteCustomerAccountCommand('secret'));

        self::assertTrue($customer->isAnonymized());
        self::assertSame(1, $this->customers->saveCount);
    }

    public function testWrongPasswordIsRefused(): void
    {
        $customer = $this->customer()->setPassword('hashed:secret');

        try {
            ($this->deleteAccount)($customer, new DeleteCustomerAccountCommand('wrong'));
            self::fail('InvalidPassword expected.');
        } catch (InvalidPassword) {
        }

        self::assertFalse($customer->isAnonymized());
        self::assertSame(0, $this->customers->saveCount);
    }
}
