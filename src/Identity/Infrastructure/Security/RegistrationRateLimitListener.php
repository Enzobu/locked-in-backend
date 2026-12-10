<?php

namespace App\Identity\Infrastructure\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Throttles POST /api/register by client IP. Runs on kernel.request, after
 * routing and before API Platform deserializes and validates the body, so
 * invalid payloads also consume the quota.
 */
#[AsEventListener(event: KernelEvents::REQUEST)]
final class RegistrationRateLimitListener
{
    private const ROUTE = 'api_customer_register';

    public function __construct(
        private readonly RateLimiterFactoryInterface $registrationLimiter,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->attributes->get('_route') !== self::ROUTE) {
            return;
        }

        $limiter = $this->registrationLimiter->create($request->getClientIp() ?? 'anonymous');
        if (!$limiter->consume(1)->isAccepted()) {
            $event->setResponse(new JsonResponse(
                ['message' => 'Too many registration attempts. Please try again later.'],
                Response::HTTP_TOO_MANY_REQUESTS,
            ));
        }
    }
}
