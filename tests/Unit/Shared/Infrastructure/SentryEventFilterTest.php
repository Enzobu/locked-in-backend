<?php

namespace App\Tests\Unit\Shared\Infrastructure;

use ApiPlatform\Validator\Exception\ValidationException;
use App\Shared\Infrastructure\Monitoring\SentryEventFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\UserDataBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * #95: Sentry only receives server errors, without personal data.
 */
final class SentryEventFilterTest extends TestCase
{
    /**
     * @return iterable<string, array{\Throwable}>
     */
    public static function clientErrors(): iterable
    {
        yield 'not found' => [new NotFoundHttpException()];
        yield 'rate limited' => [new TooManyRequestsHttpException()];
        yield 'bad credentials' => [new BadCredentialsException()];
        yield 'access denied' => [new AccessDeniedException()];
        yield 'validation' => [new ValidationException(new ConstraintViolationList())];
    }

    #[DataProvider('clientErrors')]
    public function testClientErrorsAreDropped(\Throwable $exception): void
    {
        self::assertNull((new SentryEventFilter())(Event::createEvent(), EventHint::fromArray(['exception' => $exception])));
    }

    public function testServerErrorsAreSent(): void
    {
        $filter = new SentryEventFilter();

        self::assertNotNull($filter(Event::createEvent(), EventHint::fromArray(['exception' => new \RuntimeException('boom')])));
        self::assertNotNull($filter(Event::createEvent(), EventHint::fromArray(['exception' => new ServiceUnavailableHttpException()])));
        self::assertNotNull($filter(Event::createEvent(), null));
    }

    public function testPersonalDataIsRemoved(): void
    {
        $event = Event::createEvent();
        $event->setUser(UserDataBag::createFromArray(['id' => '42', 'email' => 'jane@example.com', 'ip_address' => '203.0.113.7', 'username' => 'jane@example.com']));
        $event->setRequest([
            'url' => 'https://api.example.com/api/login',
            'method' => 'POST',
            'data' => ['email' => 'jane@example.com', 'password' => 'secret'],
            'cookies' => ['a' => 'b'],
            'env' => ['REMOTE_ADDR' => '203.0.113.7'],
        ]);

        $filtered = (new SentryEventFilter())($event, null);

        self::assertNotNull($filtered);
        self::assertSame('42', $filtered->getUser()?->getId());
        self::assertNull($filtered->getUser()?->getEmail());
        self::assertNull($filtered->getUser()?->getIpAddress());
        self::assertNull($filtered->getUser()?->getUsername());
        self::assertSame(['url' => 'https://api.example.com/api/login', 'method' => 'POST'], $filtered->getRequest());
    }
}
