<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ExerciseProgress;
use App\Entity\Exercise;
use App\Entity\Lesson;
use App\Entity\Profession;
use App\Entity\User;
use App\Enum\TopicArea;
use App\Repository\ExerciseRepository;
use App\Repository\LessonRepository;
use App\Repository\ProfessionRepository;
use App\Repository\TopicRepository;
use App\Security\Voter\LessonVoter;
use App\Service\ProgressService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LearnController extends AbstractController
{
    #[Route('/learn', name: 'app_learn', methods: ['GET'])]
    public function index(ProfessionRepository $professions): Response
    {
        return $this->render('learn/index.html.twig', [
            'professions' => $professions->findActive(),
        ]);
    }

    #[Route('/learn/{professionSlug}', name: 'app_learn_profession', methods: ['GET'], requirements: ['professionSlug' => '[a-z0-9-]+'])]
    public function profession(
        string $professionSlug,
        ProfessionRepository $professions,
        TopicRepository $topics,
    ): Response {
        $profession = $this->findProfession($professions, $professionSlug);

        return $this->render('learn/profession.html.twig', [
            'profession' => $profession,
            'schoolTopics' => $topics->findForProfessionByArea($profession, TopicArea::School),
            'companyTopics' => $topics->findForProfessionByArea($profession, TopicArea::Company),
        ]);
    }

    #[Route('/learn/{professionSlug}/{topicSlug}', name: 'app_learn_topic', methods: ['GET'], requirements: ['professionSlug' => '[a-z0-9-]+', 'topicSlug' => '[a-z0-9-]+'])]
    public function topic(
        string $professionSlug,
        string $topicSlug,
        ProfessionRepository $professions,
        TopicRepository $topics,
        LessonRepository $lessons,
    ): Response {
        $profession = $this->findProfession($professions, $professionSlug);
        $topic = $topics->findOneByProfessionAndSlug($profession, $topicSlug);

        if (null === $topic) {
            throw $this->createNotFoundException('Topic not found.');
        }

        return $this->render('learn/topic.html.twig', [
            'profession' => $profession,
            'topic' => $topic,
            'lessons' => $lessons->findPublishedByTopic($topic),
        ]);
    }

    #[Route('/learn/{professionSlug}/{topicSlug}/{lessonSlug}', name: 'app_learn_lesson', methods: ['GET'], requirements: ['professionSlug' => '[a-z0-9-]+', 'topicSlug' => '[a-z0-9-]+', 'lessonSlug' => '[a-z0-9-]+'])]
    public function lesson(
        string $professionSlug,
        string $topicSlug,
        string $lessonSlug,
        Request $request,
        ProfessionRepository $professions,
        TopicRepository $topics,
        LessonRepository $lessons,
        ExerciseRepository $exercises,
        ProgressService $progress,
    ): Response {
        $profession = $this->findProfession($professions, $professionSlug);
        $topic = $topics->findOneByProfessionAndSlug($profession, $topicSlug);

        if (null === $topic) {
            throw $this->createNotFoundException('Topic not found.');
        }

        $lesson = $lessons->findOneByTopicAndSlug($topic, $lessonSlug);

        if (!$lesson instanceof Lesson || !$this->isGranted(LessonVoter::VIEW, $lesson)) {
            // Unpublished lessons must not reveal their existence.
            throw $this->createNotFoundException('Lesson not found.');
        }

        $showPassed = '1' === $request->query->getString('show_passed');
        $user = $this->getUser();
        $passedCount = 0;

        if ($user instanceof User) {
            $items = $progress->forLesson($user, $lesson);
            $passedCount = \count(array_filter($items, static fn (ExerciseProgress $item): bool => $item->passed));
            $visible = $showPassed
                ? $items
                : array_values(array_filter($items, static fn (ExerciseProgress $item): bool => !$item->passed));
        } else {
            $visible = array_map(
                static fn (Exercise $exercise): ExerciseProgress => new ExerciseProgress($exercise, 0, 0, false),
                $exercises->findPublishedByLesson($lesson),
            );
        }

        return $this->render('learn/lesson.html.twig', [
            'profession' => $profession,
            'topic' => $topic,
            'lesson' => $lesson,
            'exercises' => $visible,
            'showPassed' => $showPassed,
            'passedCount' => $passedCount,
        ]);
    }

    private function findProfession(ProfessionRepository $professions, string $slug): Profession
    {
        $profession = $professions->findOneBySlug($slug);

        if (null === $profession || !$profession->isActive()) {
            throw $this->createNotFoundException('Profession not found.');
        }

        return $profession;
    }
}
