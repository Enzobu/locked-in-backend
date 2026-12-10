<?php

namespace App\Shared\Infrastructure\Api;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Lets an API Platform processor pick the status of a successful response when
 * it depends on the outcome (an operation declares a single status), e.g. 200
 * instead of 201 when an idempotent creation reuses an existing record.
 */
#[AsEventListener(event: KernelEvents::RESPONSE)]
final class ResponseStatus
{
    private const ATTRIBUTE = '_app_response_status';

    public static function override(Request $request, int $status): void
    {
        $request->attributes->set(self::ATTRIBUTE, $status);
    }

    public function __invoke(ResponseEvent $event): void
    {
        $status = $event->getRequest()->attributes->get(self::ATTRIBUTE);
        $response = $event->getResponse();

        // Only rewrites a successful response: an error raised after the
        // processor keeps its own status.
        if (is_int($status) && $response->isSuccessful()) {
            $response->setStatusCode($status);
        }
    }
}
