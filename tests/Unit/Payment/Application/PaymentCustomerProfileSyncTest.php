<?php

namespace App\Tests\Unit\Payment\Application;

use App\Payment\Application\PaymentCustomerProfileSync;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\InMemoryPaymentGateway;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

#[CoversClass(PaymentCustomerProfileSync::class)]
final class PaymentCustomerProfileSyncTest extends TestCase
{
    use BookingFixtures;

    private InMemoryPaymentGateway $gateway;

    /** @var list<string> */
    private array $warnings = [];

    private PaymentCustomerProfileSync $sync;

    protected function setUp(): void
    {
        $this->gateway = new InMemoryPaymentGateway();
        $logger = new class ($this->warnings) extends AbstractLogger {
            /** @param list<string> $warnings */
            public function __construct(private array &$warnings)
            {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->warnings[] = (string) $message;
            }
        };
        $this->sync = new PaymentCustomerProfileSync($this->gateway, $logger);
    }

    public function testSendsTheEmailNameAndPhone(): void
    {
        $customer = $this->customer('cus_42');
        $customer->setEmail('new@test.com')->setLastname('King')->setPhone('+33612345678');

        $this->sync->sync($customer);

        self::assertSame([['cus_42', 'new@test.com', 'Ada King', '+33612345678']], $this->gateway->callsTo('updateCustomer'));
    }

    public function testAnEmptyPhoneClearsTheProviderOne(): void
    {
        $this->sync->sync($this->customer('cus_42'));

        self::assertSame('', $this->gateway->callsTo('updateCustomer')[0][3]);
    }

    public function testACustomerWithoutProviderCustomerIsSkipped(): void
    {
        $this->sync->sync($this->customer());
        $this->sync->sync($this->customer(''));

        self::assertSame([], $this->gateway->calls);
    }

    public function testAnAnonymizedCustomerIsSkipped(): void
    {
        $customer = $this->customer('cus_42');
        $customer->anonymize(new \DateTimeImmutable());

        $this->sync->sync($customer);

        self::assertSame([], $this->gateway->calls);
    }

    public function testAProviderFailureIsLoggedNotThrown(): void
    {
        $this->gateway->failing = true;

        $this->sync->sync($this->customer('cus_42'));

        self::assertCount(1, $this->gateway->callsTo('updateCustomer'));
        self::assertCount(1, $this->warnings);
    }
}
