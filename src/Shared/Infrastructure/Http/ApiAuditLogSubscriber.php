<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Structured log of every business action received by the API (#95), on the
 * "audit" channel (JSON on stderr in production, see monolog.yaml).
 *
 * One line per write request on /api (logins, reservations, locker
 * openings, payments, Stripe webhooks, back-office changes) and per server
 * error anywhere, written after the response is sent. Only what identifies
 * the action is logged: method, route, path (ids only), status, duration and
 * the internal id and type of the authenticated account. Never the body, the
 * query string, the headers, an email address or an IP address (the client IP
 * is in the reverse proxy log).
 */
#[WithMonologChannel('audit')]
final class ApiAuditLogSubscriber implements EventSubscriberInterface
{
    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly TokenStorageInterface $tokenStorage,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => 'onKernelTerminate'];
    }

    public function onKernelTerminate(TerminateEvent $event): void
    {
        $request = $event->getRequest();
        $status = $event->getResponse()->getStatusCode();
        $isApiWrite = \in_array($request->getMethod(), self::WRITE_METHODS, true)
            && preg_match('#^/api(/|$)#', $request->getPathInfo()) === 1;

        if (!$isApiWrite && $status < 500) {
            return;
        }

        $context = [
            'method' => $request->getMethod(),
            'route' => $request->attributes->get('_route'),
            'path' => $request->getPathInfo(),
            'status' => $status,
            'duration_ms' => self::durationMs($request->server->get('REQUEST_TIME_FLOAT')),
        ] + $this->account();

        // 5xx are already logged with their exception (and sent to Sentry) by
        // the framework: warning here, so that they are not reported twice.
        $level = match (true) {
            $status >= 500 => LogLevel::WARNING,
            $status >= 400 => LogLevel::NOTICE,
            default => LogLevel::INFO,
        };

        $this->logger->log($level, 'API request {method} {route} answered {status}.', $context);
    }

    /**
     * @return array{account_type: string|null, account_id: int|string|null}
     */
    private function account(): array
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        if ($user === null) {
            return ['account_type' => null, 'account_id' => null];
        }

        $id = method_exists($user, 'getId') ? $user->getId() : null;

        return [
            'account_type' => \in_array('ROLE_CUSTOMER', $user->getRoles(), true) ? 'customer' : 'backoffice',
            'account_id' => \is_int($id) || \is_string($id) ? $id : null,
        ];
    }

    private static function durationMs(mixed $start): ?int
    {
        return \is_float($start) ? (int) round((microtime(true) - $start) * 1000) : null;
    }
}
