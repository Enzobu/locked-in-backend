<?php

namespace App\Tests\Unit\Identity\Application;

use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Exception\UnknownCatalogReference;
use App\Identity\Application\ChangeAccountActivation\ChangeAccountActivation;
use App\Identity\Application\CreateBackOfficeUser\CreateBackOfficeUser;
use App\Identity\Application\CreateBackOfficeUser\CreateBackOfficeUserCommand;
use App\Identity\Application\SetCustomerPassword\SetCustomerPassword;
use App\Identity\Application\UpdateBackOfficeUser\UpdateBackOfficeUser;
use App\Identity\Application\UpdateBackOfficeUser\UpdateBackOfficeUserCommand;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Exception\CannotDeactivateOwnAccount;
use App\Identity\Domain\Exception\CustomerAnonymized;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Tests\Double\Identity\InMemoryAccountMailer;
use App\Tests\Unit\Catalog\Application\InMemoryCatalog;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Identity use cases behind the admin API (#108): back-office users, customer
 * password reset, account (de)activation.
 */
final class AdminAccountUseCasesTest extends TestCase
{
    private InMemoryUserRepository $users;
    private InMemoryCustomerRepository $customers;
    private InMemoryCatalog $catalog;
    private UserPasswordHasherInterface $hasher;
    private Company $company;
    private InMemoryAccountMailer $mailer;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->customers = new InMemoryCustomerRepository();
        $this->mailer = new InMemoryAccountMailer();
        $this->catalog = new InMemoryCatalog();
        $this->company = $this->catalog->add((new Company())->setName('Acme'), 1);
        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('hashPassword')->willReturnCallback(static fn ($account, string $plain) => 'hashed:'.$plain);
        $this->hasher = $hasher;
    }

    public function testCreateBackOfficeUser(): void
    {
        $user = $this->create()(new CreateBackOfficeUserCommand(' Op@Test.com', 'password', 'Op', 'Erator', 1, ['ROLE_ADMIN']));

        self::assertSame('op@test.com', $user->getEmail());
        self::assertSame('hashed:password', $user->getPassword());
        self::assertSame($this->company, $user->getCompany());
        self::assertContains('ROLE_ADMIN', $user->getRoles());
        self::assertSame([$user], $this->users->users);
    }

    public function testCreateBackOfficeUserRefusesATakenEmailOrAnUnknownCompany(): void
    {
        $this->users->users[] = (new User())->setEmail('op@test.com');

        try {
            $this->create()(new CreateBackOfficeUserCommand('op@test.com', 'password', 'Op', 'Erator', 1));
            self::fail('Duplicate email accepted.');
        } catch (EmailAlreadyInUse) {
        }

        $this->expectException(UnknownCatalogReference::class);
        $this->create()(new CreateBackOfficeUserCommand('new@test.com', 'password', 'Op', 'Erator', 99));
    }

    public function testUpdateBackOfficeUser(): void
    {
        $user = (new User())->setEmail('op@test.com')->setFirstname('Op')->setPassword('old');
        $this->users->users[] = $user;
        $update = new UpdateBackOfficeUser($this->users, $this->catalog->companies(), $this->hasher);

        $update($user, new UpdateBackOfficeUserCommand(plainPassword: 'new-password', companyId: 1, roles: ['ROLE_OPERATOR']));

        self::assertSame('Op', $user->getFirstname());
        self::assertSame('hashed:new-password', $user->getPassword());
        self::assertSame(2, $user->getSessionVersion(), 'a new password revokes the sessions');
        self::assertSame($this->company, $user->getCompany());

        $this->users->users[] = (new User())->setEmail('other@test.com');
        $this->expectException(EmailAlreadyInUse::class);
        $update($user, new UpdateBackOfficeUserCommand(email: 'OTHER@test.com'));
    }

    public function testSetCustomerPassword(): void
    {
        $customer = (new Customer())->setEmail('c@test.com');

        (new SetCustomerPassword($this->customers, $this->hasher, $this->mailer))($customer, 'new-password');

        self::assertSame('hashed:new-password', $customer->getPassword());
        self::assertSame(1, $this->customers->saveCount);
        self::assertSame(2, $customer->getSessionVersion(), 'the sessions are revoked');
        self::assertSame(['password_changed'], $this->mailer->types());
    }

    public function testCustomerActivation(): void
    {
        $customer = (new Customer())->setEmail('c@test.com');
        $activation = new ChangeAccountActivation($this->customers, $this->users);

        $activation->deactivateCustomer($customer);
        self::assertTrue($customer->isDeleted());
        self::assertNotNull($customer->getDeletedAt());

        $activation->reactivateCustomer($customer);
        self::assertFalse($customer->isDeleted());
        self::assertNull($customer->getDeletedAt());
    }

    public function testAnAnonymizedCustomerCannotGetAPasswordNorBeReactivated(): void
    {
        $customer = (new Customer())->setEmail('c@test.com');
        $customer->anonymize(new \DateTimeImmutable());

        try {
            (new SetCustomerPassword($this->customers, $this->hasher, $this->mailer))($customer, 'new-password');
            self::fail('Password set on an anonymized account.');
        } catch (CustomerAnonymized) {
        }

        $this->expectException(CustomerAnonymized::class);
        (new ChangeAccountActivation($this->customers, $this->users))->reactivateCustomer($customer);
    }

    public function testBackOfficeUserCannotDeactivateItself(): void
    {
        $activation = new ChangeAccountActivation($this->customers, $this->users);
        $admin = $this->catalog->add((new User())->setEmail('admin@test.com'), 1);
        $operator = $this->catalog->add((new User())->setEmail('op@test.com'), 2);

        $activation->deactivateUser($operator, $admin);
        self::assertTrue($operator->isDeleted());
        $activation->reactivateUser($operator);
        self::assertFalse($operator->isDeleted());

        $this->expectException(CannotDeactivateOwnAccount::class);
        $activation->deactivateUser($admin, $admin);
    }

    private function create(): CreateBackOfficeUser
    {
        return new CreateBackOfficeUser($this->users, $this->catalog->companies(), $this->hasher);
    }
}
