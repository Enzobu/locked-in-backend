<?php

namespace App\Identity\Infrastructure\Http;

use App\Identity\Domain\Entity\Customer;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/**
 * Language of the API messages, the validation errors first (#84): the
 * Accept-Language header when it names a supported language (what the app
 * displays right now), else the locale of the authenticated customer (the
 * language of their emails, Customer::locale), else English (default_locale).
 *
 * Runs after the firewall (priority 8) to know the customer, so it sets the
 * locale of the locale-aware services itself, as LocaleAwareListener does
 * earlier with the request locale.
 */
final class ApiLocaleSubscriber implements EventSubscriberInterface
{
    /**
     * @param iterable<LocaleAwareInterface> $localeAwareServices
     */
    public function __construct(
        private readonly Security $security,
        #[AutowireIterator('kernel.locale_aware')]
        private readonly iterable $localeAwareServices,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onKernelRequest', 7]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || preg_match('#^/api(/|$)#', $request->getPathInfo()) !== 1) {
            return;
        }

        $locale = self::fromHeader($request) ?? $this->customerLocale();
        if ($locale === null) {
            return;
        }

        $request->setLocale($locale);
        foreach ($this->localeAwareServices as $service) {
            $service->setLocale($locale);
        }
    }

    /**
     * First language of the header that is supported, region ignored (fr-CA: fr).
     */
    public static function fromHeader(Request $request): ?string
    {
        if (!$request->headers->has('Accept-Language')) {
            return null;
        }
        foreach ($request->getLanguages() as $language) {
            $primary = strtolower(explode('_', $language)[0]);
            if (\in_array($primary, Customer::LOCALES, true)) {
                return $primary;
            }
        }

        return null;
    }

    private function customerLocale(): ?string
    {
        $user = $this->security->getUser();

        return $user instanceof Customer ? $user->getLocale() : null;
    }
}
