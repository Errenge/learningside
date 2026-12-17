<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ProfessionRepository;
use App\Service\DailyFactSelector;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    public function __construct(
        #[Autowire('%app.timezone%')]
        private readonly string $timezone,
    ) {
    }

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(DailyFactSelector $selector, ProfessionRepository $professions): Response
    {
        $profession = $professions->findDefault();
        $today = new \DateTimeImmutable('today', new \DateTimeZone($this->timezone));

        return $this->render('home/index.html.twig', [
            'dailyFact' => $selector->forDate($today, $profession),
        ]);
    }
}
