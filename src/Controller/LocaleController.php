<?php

declare(strict_types=1);

namespace App\Controller;

use App\EventListener\LocaleListener;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LocaleController extends AbstractController
{
    #[Route('/locale/{locale}', name: 'app_locale', methods: ['GET'], requirements: ['locale' => 'en|de'])]
    public function switch(string $locale, Request $request): Response
    {
        if (!\in_array($locale, LocaleListener::SUPPORTED_LOCALES, true)) {
            throw $this->createNotFoundException();
        }

        $request->getSession()->set('_locale', $locale);

        $target = $this->safeRedirectTarget($request->headers->get('referer'), $request);

        if (null !== $target) {
            return $this->redirect($target);
        }

        return $this->redirectToRoute('app_home');
    }

    /**
     * Only redirect back to the same origin (scheme, host and port must match
     * exactly); the target is reduced to path + query to rule out open redirects.
     */
    private function safeRedirectTarget(?string $referer, Request $request): ?string
    {
        if (null === $referer || '' === $referer) {
            return null;
        }

        $parts = parse_url($referer);

        if (!\is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $port = $parts['port'] ?? ('https' === $scheme ? 443 : 80);

        if (!\in_array($scheme, ['http', 'https'], true)
            || $scheme !== $request->getScheme()
            || $host !== strtolower($request->getHost())
            || $port !== $request->getPort()
        ) {
            return null;
        }

        $path = $parts['path'] ?? '/';

        if (!str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return null;
        }

        return $path.(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
