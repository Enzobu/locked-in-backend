<?php

namespace App\Tests\Unit\Shared\Infrastructure;

use App\Shared\Infrastructure\Http\ApiAuditLogSubscriber;
use App\Tests\Double\AuditedCustomer;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * #95: one structured log line per business action, without personal data.
 */
final class ApiAuditLogSubscriberTest extends TestCase
{
    /** @var list<array{level: mixed, message: string, context: array<mixed>}> */
    private array $records = [];
    private TokenStorage $tokenStorage;

    protected function setUp(): void
    {
        $this->records = [];
        $this->tokenStorage = new TokenStorage();
    }

    public function testApiWritesAreLoggedWithTheAccountIdOnly(): void
    {
        $this->authenticate(new AuditedCustomer(42, 'jane@example.com'));
        $request = Request::create('/api/reservations/7/open?token=secret', 'POST', content: '{"password":"secret"}');
        $request->attributes->set('_route', 'api_reservations_open');

        $this->terminate($request, new Response('', 200));

        self::assertCount(1, $this->records);
        self::assertSame('info', $this->records[0]['level']);
        $context = $this->records[0]['context'];
        self::assertSame('POST', $context['method']);
        self::assertSame('api_reservations_open', $context['route']);
        self::assertSame('/api/reservations/7/open', $context['path']);
        self::assertSame(200, $context['status']);
        self::assertSame('customer', $context['account_type']);
        self::assertSame(42, $context['account_id']);

        $serialized = json_encode($this->records, \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('jane@example.com', $serialized);
        self::assertStringNotContainsString('secret', $serialized);
    }

    public function testClientErrorsAreNoticesAndAnonymousCallsHaveNoAccount(): void
    {
        $this->terminate(Request::create('/api/login', 'POST'), new Response('', 401));

        self::assertSame('notice', $this->records[0]['level']);
        self::assertNull($this->records[0]['context']['account_id']);
        self::assertNull($this->records[0]['context']['account_type']);
    }

    public function testReadsAreNotLoggedButServerErrorsAre(): void
    {
        $this->terminate(Request::create('/api/reservations'), new Response('', 200));
        $this->terminate(Request::create('/health', 'POST'), new Response('', 405));
        self::assertSame([], $this->records);

        $this->terminate(Request::create('/api/reservations'), new Response('', 503));
        self::assertCount(1, $this->records);
        self::assertSame('warning', $this->records[0]['level']);
    }

    public function testBackOfficeAccountsAreTypedAsSuch(): void
    {
        $this->authenticate(new InMemoryUser('operator@example.com', null, ['ROLE_OPERATOR']));

        $this->terminate(Request::create('/api/admin/lockers/3/price', 'PUT'), new Response('', 200));

        self::assertSame('backoffice', $this->records[0]['context']['account_type']);
        self::assertNull($this->records[0]['context']['account_id']);
    }

    private function authenticate(UserInterface $user): void
    {
        $this->tokenStorage->setToken(new UsernamePasswordToken($user, 'api', $user->getRoles()));
    }

    private function terminate(Request $request, Response $response): void
    {
        $records = &$this->records;
        $logger = new class ($records) extends AbstractLogger {
            /** @param list<array{level: mixed, message: string, context: array<mixed>}> $records */
            public function __construct(private array &$records)
            {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
            }
        };

        (new ApiAuditLogSubscriber($logger, $this->tokenStorage))->onKernelTerminate(
            new TerminateEvent($this->createStub(HttpKernelInterface::class), $request, $response),
        );
    }
}
