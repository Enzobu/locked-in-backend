<?php

namespace App\Identity\Infrastructure\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Throttles the public account endpoints by client IP (#62). Runs on
 * kernel.request, after routing and before API Platform deserializes and
 * validates the body, so invalid payloads also consume the quota.
 *
 * Each limiter is shared by the routes of the same kind:
 * - `registration`: account creation;
 * - `account_email_ip`: requests that send an email (forgotten password, new
 *   confirmation link), customer and back office;
 * - `account_token`: redemption of an emailed token (email confirmation,
 *   password reset). Tokens cannot be guessed (256 bits); this only caps abuse.
 *
 * The number of emails sent to a single address is capped separately
 * (AccountEmailThrottle), without changing the answer.
 */
#[AsEventListener(event: KernelEvents::REQUEST)]
final class PublicEndpointRateLimitListener
{
    private const LIMITERS = [
        'api_customer_register' => 'registration',
        'api_customer_resend_verification' => 'account_email_ip',
        'api_password_forgot' => 'account_email_ip',
        'api_admin_password_forgot' => 'account_email_ip',
        'api_customer_verify_email' => 'account_token',
        'api_password_reset' => 'account_token',
        'api_admin_password_reset' => 'account_token',
    ];

    /** @var array<string, RateLimiterFactoryInterface> */
    private readonly array $factories;

    public function __construct(
        #[Autowire(service: 'limiter.registration')]
        RateLimiterFactoryInterface $registrationLimiter,
        #[Autowire(service: 'limiter.account_email_ip')]
        RateLimiterFactoryInterface $accountEmailIpLimiter,
        #[Autowire(service: 'limiter.account_token')]
        RateLimiterFactoryInterface $accountTokenLimiter,
    ) {
        $this->factories = [
            'registration' => $registrationLimiter,
            'account_email_ip' => $accountEmailIpLimiter,
            'account_token' => $accountTokenLimiter,
        ];
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $limiterName = self::LIMITERS[$request->attributes->get('_route')] ?? null;
        if (!$event->isMainRequest() || $limiterName === null) {
            return;
        }

        $limit = $this->factories[$limiterName]->create($request->getClientIp() ?? 'anonymous')->consume();
        if (!$limit->isAccepted()) {
            $event->setResponse(new JsonResponse(
                ['message' => 'Too many requests. Please try again later.'],
                Response::HTTP_TOO_MANY_REQUESTS,
                ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())],
            ));
        }
    }
}
