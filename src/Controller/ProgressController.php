<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\ProgressService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class ProgressController extends AbstractController
{
    #[Route('/progress', name: 'app_progress', methods: ['GET'])]
    public function index(Request $request, #[CurrentUser] User $user, ProgressService $progress): Response
    {
        $topics = $progress->overview($user);
        $showPassed = '1' === $request->query->getString('show_passed');
        $hasPassed = false;

        foreach ($topics as $topic) {
            if ($topic->getPassed() > 0) {
                $hasPassed = true;
                break;
            }
        }

        return $this->render('progress/index.html.twig', [
            'topics' => $topics,
            'showPassed' => $showPassed,
            'hasPassed' => $hasPassed,
        ]);
    }
}
