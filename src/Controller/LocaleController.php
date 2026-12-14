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

        $referer = $request->headers->get('referer');

        if (null !== $referer && str_starts_with($referer, $request->getSchemeAndHttpHost())) {
            return $this->redirect($referer);
        }

        return $this->redirectToRoute('app_home');
    }
}
