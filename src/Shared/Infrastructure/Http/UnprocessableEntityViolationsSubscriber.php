<?php

namespace App\Shared\Infrastructure\Http;

use ApiPlatform\State\Util\RequestAttributesExtractor;
use ApiPlatform\Validator\Exception\ValidationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Every 422 of the API has the same body (#84): the one of a validation error,
 * with `violations`. A business rule answered with a 422 (booking window,
 * refund amount, legal documents…) becomes a single violation:
 *
 * - `propertyPath`: empty, the rule is about the request as a whole;
 * - `code`: the business exception in snake case (`invalid_booking_window`),
 *   stable, for the app to pick its own text; `unprocessable_entity` when
 *   the 422 is not caused by a business exception;
 * - `message`: translated like the validation messages when it is a fixed
 *   text (translations/validators.*.yaml), in English otherwise.
 *
 * Only on API Platform routes, where the error is rendered by API Platform.
 */
final class UnprocessableEntityViolationsSubscriber implements EventSubscriberInterface
{
    public const DEFAULT_CODE = 'unprocessable_entity';

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public static function getSubscribedEvents(): array
    {
        // Before the logging (0) and the rendering by API Platform (-96).
        return [KernelEvents::EXCEPTION => ['onKernelException', 1]];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        if (!$exception instanceof UnprocessableEntityHttpException) {
            return;
        }
        $request = $event->getRequest();
        if (!(RequestAttributesExtractor::extractAttributes($request)['respond'] ?? $request->attributes->getBoolean('_api_respond'))) {
            return;
        }

        $template = $exception->getMessage();
        $violation = new ConstraintViolation(
            $this->translator->trans($template, [], 'validators'),
            $template,
            [],
            null,
            '',
            null,
            null,
            self::code($exception),
        );

        $event->setThrowable(new ValidationException(new ConstraintViolationList([$violation]), null, $exception));
    }

    private static function code(UnprocessableEntityHttpException $exception): string
    {
        $cause = $exception->getPrevious();
        if ($cause === null) {
            return self::DEFAULT_CODE;
        }
        $name = (new \ReflectionClass($cause))->getShortName();

        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
    }
}
