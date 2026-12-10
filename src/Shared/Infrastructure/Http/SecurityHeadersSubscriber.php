<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Security headers of every response, errors included (#86).
 *
 * The backend only serves JSON, so the policy is the strictest one: nothing
 * may be loaded, framed or sniffed from a response. HTML pages (Swagger UI and
 * the profiler, dev and test only) keep everything but the Content Security
 * Policy, which would block their scripts. HSTS is only sent over HTTPS, as
 * seen through the trusted reverse proxy (TRUSTED_PROXIES). Headers already
 * set by a controller are kept. Policy: docs/security.md.
 */
final class SecurityHeadersSubscriber implements EventSubscriberInterface
{
    public const CONTENT_SECURITY_POLICY = "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'";
    public const STRICT_TRANSPORT_SECURITY = 'max-age=31536000; includeSubDomains';

    public static function getSubscribedEvents(): array
    {
        // Late, so that the headers are added to the final response.
        return [KernelEvents::RESPONSE => ['onKernelResponse', -255]];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $headers = $event->getResponse()->headers;
        $defaults = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
        ];

        if (!str_contains((string) $headers->get('Content-Type'), 'text/html')) {
            $defaults['Content-Security-Policy'] = self::CONTENT_SECURITY_POLICY;
        }

        if ($event->getRequest()->isSecure()) {
            $defaults['Strict-Transport-Security'] = self::STRICT_TRANSPORT_SECURITY;
        }

        foreach ($defaults as $name => $value) {
            if (!$headers->has($name)) {
                $headers->set($name, $value);
            }
        }
    }
}
