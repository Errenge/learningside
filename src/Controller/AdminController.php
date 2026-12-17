<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\DailyFact;
use App\Entity\Lesson;
use App\Entity\User;
use App\Enum\ContentStatus;
use App\Repository\DailyFactRepository;
use App\Repository\LessonRepository;
use App\Repository\ProfessionRepository;
use App\Repository\TopicRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_MODERATOR)]
final class AdminController extends AbstractController
{
    private const array PENDING_STATUSES = [
        ContentStatus::Submitted,
        ContentStatus::InReview,
    ];

    #[Route('/admin', name: 'app_admin', methods: ['GET'])]
    public function index(
        LessonRepository $lessons,
        DailyFactRepository $facts,
        ProfessionRepository $professions,
        TopicRepository $topics,
    ): Response {
        $allLessons = $lessons->findAllForAdmin();
        $allFacts = $facts->findAllForAdmin();

        $pendingLessons = array_values(array_filter(
            $allLessons,
            static fn (Lesson $lesson): bool => \in_array($lesson->getStatus(), self::PENDING_STATUSES, true),
        ));
        $pendingFacts = array_values(array_filter(
            $allFacts,
            static fn (DailyFact $fact): bool => \in_array($fact->getStatus(), self::PENDING_STATUSES, true),
        ));

        return $this->render('admin/index.html.twig', [
            'lessonCount' => \count($allLessons),
            'lessonPendingCount' => \count($pendingLessons),
            'lessonPublishedCount' => \count(array_filter(
                $allLessons,
                static fn (Lesson $lesson): bool => ContentStatus::Published === $lesson->getStatus(),
            )),
            'factCount' => \count($allFacts),
            'factPendingCount' => \count($pendingFacts),
            'factPublishedCount' => \count(array_filter(
                $allFacts,
                static fn (DailyFact $fact): bool => ContentStatus::Published === $fact->getStatus(),
            )),
            'professionCount' => \count($professions->findAllForAdmin()),
            'topicCount' => \count($topics->findAllForAdmin()),
            'pendingLessons' => \array_slice($pendingLessons, 0, 5),
            'pendingFacts' => \array_slice($pendingFacts, 0, 5),
        ]);
    }
}
