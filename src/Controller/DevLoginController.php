<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dev\DemoAccounts;
use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * One-click login for demo accounts - only available in dev/test.
 */
final class DevLoginController extends AbstractController
{
    public function __construct(
        private readonly Security $security,
        private readonly UserRepository $users,
        private readonly TranslatorInterface $translator,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
    }

    #[Route('/dev/quick-login', name: 'app_dev_login', methods: ['POST'])]
    public function login(Request $request): Response
    {
        if (!DemoAccounts::isAllowedEnvironment($this->environment)) {
            throw $this->createNotFoundException();
        }

        if (!$this->isCsrfTokenValid('dev_quick_login', $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        $email = $request->request->getString('email');

        if (!\in_array($email, DemoAccounts::emails(), true)) {
            throw $this->createNotFoundException('Unknown demo account.');
        }

        $user = $this->users->findOneByEmail($email);

        if (!$user instanceof User) {
            $this->addFlash('error', 'dev.quick_login.missing');

            return $this->redirectToRoute('app_login');
        }

        $this->security->login($user, 'form_login', 'main');
        $this->addFlash('success', $this->translator->trans('dev.quick_login.success', ['%name%' => $user->getDisplayName()]));

        return $this->redirectToRoute('app_home');
    }
}
