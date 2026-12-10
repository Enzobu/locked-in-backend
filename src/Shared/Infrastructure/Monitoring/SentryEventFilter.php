<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Monitoring;

use ApiPlatform\Metadata\Exception\ProblemExceptionInterface;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\UserDataBag;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

/**
 * before_send callback of the Sentry client (#95, config/packages/sentry.yaml).
 *
 * Sentry must only raise what needs a developer: client errors (4xx: not
 * found, validation, authentication, access denied, rate limit) are normal
 * API answers and are dropped. Everything else is sent, after removing what
 * could identify a person (send_default_pii is off; this is a second net for
 * the user, the client IP and the request body or cookies).
 */
final class SentryEventFilter
{
    public function __invoke(Event $event, ?EventHint $hint): ?Event
    {
        if (self::isClientError($hint?->exception)) {
            return null;
        }

        $user = $event->getUser();
        if ($user !== null) {
            // Keep the internal id only: no email, username or IP address.
            $event->setUser($user->getId() !== null ? UserDataBag::createFromUserIdentifier($user->getId()) : null);
        }

        $request = $event->getRequest();
        if ($request !== []) {
            unset($request['data'], $request['cookies'], $request['env']);
            $event->setRequest($request);
        }

        return $event;
    }

    public static function isClientError(?\Throwable $exception): bool
    {
        if ($exception === null) {
            return false;
        }

        if ($exception instanceof AuthenticationException || $exception instanceof AccessDeniedException) {
            return true;
        }

        if ($exception instanceof HttpExceptionInterface) {
            return $exception->getStatusCode() < 500;
        }

        if ($exception instanceof ProblemExceptionInterface && $exception->getStatus() !== null) {
            return $exception->getStatus() < 500;
        }

        return false;
    }
}
