<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Enforces an active account and the mandatory password change for managed
 * accounts on every request (server-side, not only in the UI).
 */
final class AccountEnforcementSubscriber implements EventSubscriberInterface
{
    private const array PASSWORD_CHANGE_ALLOWED_ROUTES = [
        'app_account_password',
        'app_logout',
        'app_locale',
    ];

    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 0],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $route = $request->attributes->get('_route');

        if ('app_logout' === $route) {
            return;
        }

        $user = $this->tokenStorage->getToken()?->getUser();

        if (!$user instanceof User) {
            return;
        }

        if (!$user->isActive()) {
            $this->tokenStorage->setToken(null);

            if ($request->hasSession()) {
                $session = $request->getSession();
                $session->invalidate();

                if ($session instanceof FlashBagAwareSessionInterface) {
                    $session->getFlashBag()->add('error', 'account.flash.disabled');
                }
            }

            if ('app_login' !== $route) {
                $event->setResponse(new RedirectResponse($this->urlGenerator->generate('app_login')));
            }

            return;
        }

        if (null === $route || !$user->isPasswordChangeRequired()) {
            return;
        }

        if (!\in_array($route, self::PASSWORD_CHANGE_ALLOWED_ROUTES, true)) {
            $event->setResponse(new RedirectResponse($this->urlGenerator->generate('app_account_password')));
        }
    }
}
