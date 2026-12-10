<?php

namespace App\Shared\Infrastructure\Http;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Exception\UnexpectedValueException;

/**
 * Explicit 400 for a body field of the wrong type (#85).
 *
 * API Platform wraps the error of a field of an input DTO in a generic "The
 * input data is misformatted.". When the error was written for the client
 * (a date without an offset: "startsAt must be an ISO 8601 date and time
 * with an offset..."), its message becomes the detail of the 400. Runs
 * before the exception listener of API Platform (priority -96).
 */
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: 0)]
final class DenormalizationErrorListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        if (!$exception instanceof UnexpectedValueException || $exception instanceof NotNormalizableValueException) {
            return;
        }

        $previous = $exception->getPrevious();
        if ($previous instanceof NotNormalizableValueException && $previous->canUseMessageForUser() === true) {
            $event->setThrowable(new BadRequestHttpException($previous->getMessage(), $exception));
        }
    }
}
