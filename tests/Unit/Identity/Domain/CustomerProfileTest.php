<?php

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\Entity\Customer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Phone number and pending email of the customer profile (#78, #65).
 */
final class CustomerProfileTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function acceptedPhones(): iterable
    {
        yield 'E.164' => ['+33612345678', '+33612345678'];
        yield 'spaces' => ['+33 6 12 34 56 78', '+33612345678'];
        yield 'dots and dashes' => ['+33.6.12-34-56-78', '+33612345678'];
        yield 'parentheses' => ['+1 (415) 555-2671', '+14155552671'];
        yield '00 prefix' => ['0041 79 123 45 67', '+41791234567'];
    }

    #[DataProvider('acceptedPhones')]
    public function testThePhoneIsStoredInE164(string $input, string $stored): void
    {
        self::assertSame($stored, (new Customer())->setPhone($input)->getPhone());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedPhones(): iterable
    {
        yield 'national format' => ['06 12 34 56 78'];
        yield 'letters' => ['+33 6 CALL ME'];
        yield 'too short' => ['+3361234'];
        yield 'too long' => ['+3361234567890123'];
        yield 'country code 0' => ['+0612345678'];
    }

    #[DataProvider('refusedPhones')]
    public function testAPhoneOutsideTheInternationalFormatIsRefused(string $input): void
    {
        self::assertFalse(Customer::isValidPhone(Customer::normalizePhone($input)));

        $this->expectException(\InvalidArgumentException::class);
        (new Customer())->setPhone($input);
    }

    public function testAnEmptyPhoneRemovesTheNumber(): void
    {
        $customer = (new Customer())->setPhone('+33612345678');

        self::assertNull($customer->setPhone(' ')->getPhone());
        self::assertNull($customer->setPhone('+33612345678')->setPhone(null)->getPhone());
    }

    public function testAnEmailChangeIsAppliedOnlyOnceConfirmed(): void
    {
        $customer = (new Customer())->setEmail('old@test.com');

        $customer->requestEmailChange(' NEW@Test.com ');
        self::assertSame('old@test.com', $customer->getEmail());
        self::assertSame('new@test.com', $customer->getPendingEmail());

        $previous = $customer->confirmEmailChange(new \DateTimeImmutable('2026-12-10'));
        self::assertSame('old@test.com', $previous);
        self::assertSame('new@test.com', $customer->getEmail());
        self::assertNull($customer->getPendingEmail());
        self::assertTrue($customer->isEmailVerified());
    }

    public function testNothingToConfirmWithoutPendingEmail(): void
    {
        $this->expectException(\LogicException::class);
        (new Customer())->setEmail('old@test.com')->confirmEmailChange(new \DateTimeImmutable());
    }

    public function testTheBackOfficeReplacesTheEmailUnverified(): void
    {
        $customer = (new Customer())->setEmail('old@test.com')->markEmailVerified(new \DateTimeImmutable());
        $customer->requestEmailChange('pending@test.com');

        $customer->replaceEmailUnverified('New@test.com');

        self::assertSame('new@test.com', $customer->getEmail());
        self::assertNull($customer->getPendingEmail());
        self::assertFalse($customer->isEmailVerified());
    }
}
