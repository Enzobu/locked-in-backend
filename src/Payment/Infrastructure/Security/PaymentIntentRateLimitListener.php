<?php

namespace App\Payment\Infrastructure\Security;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Throttles POST /api/payments/intents per authenticated account (#62): each
 * call holds a slot and creates a payment at Stripe. Runs on kernel.request
 * after the firewall (priority 8), before deserialization and validation, so
 * refused requests count too. Unauthenticated calls are left to the firewall.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 0)]
final class PaymentIntentRateLimitListener
{
    private const ROUTE = 'api_payments_create_intent';

    public function __construct(
        private readonly RateLimiterFactoryInterface $paymentIntentLimiter,
        private readonly Security $security,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->attributes->get('_route') !== self::ROUTE) {
            return;
        }

        $user = $this->security->getUser();
        if ($user === null) {
            return;
        }

        $limit = $this->paymentIntentLimiter->create('account-'.$user->getUserIdentifier())->consume();
        if (!$limit->isAccepted()) {
            $event->setResponse(new JsonResponse(
                ['message' => 'Too many payment attempts. Please try again later.'],
                Response::HTTP_TOO_MANY_REQUESTS,
                ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())],
            ));
        }
    }
}
