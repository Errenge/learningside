<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Sets the locale: stored choice (session) before browser language
 * (Accept-Language) before the default (English).
 */
final class LocaleListener
{
    /**
     * @var list<string>
     */
    public const array SUPPORTED_LOCALES = ['en', 'de'];

    public const string DEFAULT_LOCALE = 'en';

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 15)]
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        if (!$request->hasSession()) {
            $request->setLocale(self::DEFAULT_LOCALE);

            return;
        }

        $session = $request->getSession();
        $locale = $session->get('_locale');

        if (!\is_string($locale) || !\in_array($locale, self::SUPPORTED_LOCALES, true)) {
            $locale = $request->getPreferredLanguage(self::SUPPORTED_LOCALES) ?? self::DEFAULT_LOCALE;
            $session->set('_locale', $locale);
        }

        $request->setLocale($locale);
    }
}
