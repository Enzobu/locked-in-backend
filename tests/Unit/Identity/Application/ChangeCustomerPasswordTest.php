<?php

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\ChangeCustomerPassword\ChangeCustomerPassword;
use App\Identity\Application\ChangeCustomerPassword\ChangeCustomerPasswordCommand;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Exception\InvalidPassword;
use App\Identity\Domain\Exception\SamePassword;

/**
 * Password change by the authenticated customer (#64).
 */
final class ChangeCustomerPasswordTest extends AccountSecurityTestCase
{
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = (new Customer())->setEmail('c@test.com')->setPassword('hashed:current');
    }

    private function change(string $current, string $new): void
    {
        (new ChangeCustomerPassword($this->customers, $this->hasher, $this->mailer))($this->customer, new ChangeCustomerPasswordCommand($current, $new));
    }

    public function testChangesThePasswordRevokesTheSessionsAndNotifies(): void
    {
        $this->change('current', 'new-password');

        self::assertSame('hashed:new-password', $this->customer->getPassword());
        self::assertSame(2, $this->customer->getSessionVersion());
        self::assertSame(1, $this->customers->saveCount);
        self::assertSame(['password_changed'], $this->mailer->types());
    }

    public function testAWrongCurrentPasswordIsRefused(): void
    {
        try {
            $this->change('wrong', 'new-password');
            self::fail('InvalidPassword expected');
        } catch (InvalidPassword) {
        }

        self::assertSame('hashed:current', $this->customer->getPassword());
        self::assertSame(1, $this->customer->getSessionVersion());
        self::assertSame([], $this->mailer->sent);
    }

    public function testTheSamePasswordIsRefused(): void
    {
        $this->expectException(SamePassword::class);
        $this->change('current', 'current');
    }
}
