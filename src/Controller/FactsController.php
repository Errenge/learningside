<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\DailyFactRepository;
use App\Repository\ProfessionRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class FactsController extends AbstractController
{
    #[Route('/facts', name: 'app_facts', methods: ['GET'])]
    public function index(DailyFactRepository $facts, ProfessionRepository $professions): Response
    {
        return $this->render('facts/index.html.twig', [
            'facts' => $facts->findActivePublished($professions->findDefault()),
        ]);
    }
}
