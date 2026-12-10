<?php

namespace App\Tests\Unit\Payment\Application;

use App\Payment\Application\PaymentCustomerResolver;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Unit\Identity\Application\InMemoryCustomerRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PaymentCustomerResolver::class)]
final class PaymentCustomerResolverTest extends TestCase
{
    use BookingFixtures;

    private InMemoryPaymentGateway $gateway;
    private PaymentCustomerResolver $resolver;

    protected function setUp(): void
    {
        $this->gateway = new InMemoryPaymentGateway();
        $this->resolver = new PaymentCustomerResolver($this->gateway, new InMemoryCustomerRepository());
    }

    public function testTheProviderCustomerIsCreatedOnceThenReused(): void
    {
        $customer = $this->customer();

        self::assertSame('cus_1', $this->resolver->resolve($customer));
        self::assertSame('cus_1', $this->resolver->resolve($customer));

        self::assertSame('cus_1', $customer->getStripeCustomerId());
        self::assertCount(1, $this->gateway->callsTo('createCustomer'));
    }

    public function testTheIdempotencyKeyChangesWithTheCustomerDetails(): void
    {
        $customer = $this->customer();
        $this->gateway->failing = true;
        try {
            $this->resolver->resolve($customer);
        } catch (\RuntimeException) {
        }
        $customer->setEmail('changed@test.com');
        $this->gateway->failing = false;

        $this->resolver->resolve($customer);

        [$first, $second] = $this->gateway->callsTo('createCustomer');
        self::assertNotSame($first[2], $second[2]);
        self::assertStringStartsWith('customer-'.$customer->getId().'-', (string) $second[2]);
    }
}
