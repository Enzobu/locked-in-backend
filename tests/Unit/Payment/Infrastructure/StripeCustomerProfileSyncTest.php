<?php

namespace App\Tests\Unit\Payment\Infrastructure;

use App\Identity\Domain\Entity\Customer;
use App\Payment\Infrastructure\Stripe\StripeClient;
use App\Payment\Infrastructure\Stripe\StripeCustomerProfileSync;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(StripeCustomerProfileSync::class)]
final class StripeCustomerProfileSyncTest extends TestCase
{
    /** @var list<array{method: string, url: string, body: string}> */
    private array $requests = [];

    /** @var list<string> */
    private array $warnings = [];

    private function sync(Customer $customer, int $status = 200): void
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($status): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'body' => (string) ($options['body'] ?? '')];

            return new MockResponse(json_encode($status < 400 ? ['id' => 'cus_1'] : ['error' => ['message' => 'Boom']], JSON_THROW_ON_ERROR), ['http_code' => $status]);
        });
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

        (new StripeCustomerProfileSync(new StripeClient($client, 'sk_test', 'whsec_test'), $logger))->sync($customer);
    }

    private function customer(?string $stripeCustomerId = 'cus_1'): Customer
    {
        return (new Customer())
            ->setEmail('ada@test.com')
            ->setFirstname('Ada')
            ->setLastname('Byron')
            ->setStripeCustomerId($stripeCustomerId);
    }

    public function testSendsTheEmailNameAndPhone(): void
    {
        $this->sync($this->customer()->setPhone('+33612345678'));

        self::assertCount(1, $this->requests);
        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame('https://api.stripe.com/v1/customers/cus_1', $this->requests[0]['url']);
        parse_str($this->requests[0]['body'], $payload);
        self::assertSame(['email' => 'ada@test.com', 'name' => 'Ada Byron', 'phone' => '+33612345678'], $payload);
    }

    public function testAnEmptyPhoneClearsTheProviderOne(): void
    {
        $this->sync($this->customer());

        parse_str($this->requests[0]['body'], $payload);
        self::assertSame('', $payload['phone']);
    }

    public function testACustomerWithoutProviderCustomerIsSkipped(): void
    {
        $this->sync($this->customer(null));
        $this->sync($this->customer(''));

        self::assertSame([], $this->requests);
    }

    public function testAProviderFailureIsLoggedNotThrown(): void
    {
        $this->sync($this->customer(), 500);

        self::assertCount(1, $this->requests);
        self::assertCount(1, $this->warnings);
    }
}
