<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Lesson;
use App\Entity\Profession;
use App\Enum\TopicArea;
use App\Repository\LessonRepository;
use App\Repository\ProfessionRepository;
use App\Repository\TopicRepository;
use App\Security\Voter\LessonVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LearnController extends AbstractController
{
    #[Route('/lernen', name: 'app_learn', methods: ['GET'])]
    public function index(ProfessionRepository $professions): Response
    {
        return $this->render('learn/index.html.twig', [
            'professions' => $professions->findActive(),
        ]);
    }

    #[Route('/lernen/{professionSlug}', name: 'app_learn_profession', methods: ['GET'])]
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

    #[Route('/lernen/{professionSlug}/{topicSlug}', name: 'app_learn_topic', methods: ['GET'])]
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
            throw $this->createNotFoundException('Themenblock nicht gefunden.');
        }

        return $this->render('learn/topic.html.twig', [
            'profession' => $profession,
            'topic' => $topic,
            'lessons' => $lessons->findPublishedByTopic($topic),
        ]);
    }

    #[Route('/lernen/{professionSlug}/{topicSlug}/{lessonSlug}', name: 'app_learn_lesson', methods: ['GET'])]
    public function lesson(
        string $professionSlug,
        string $topicSlug,
        string $lessonSlug,
        ProfessionRepository $professions,
        TopicRepository $topics,
        LessonRepository $lessons,
    ): Response {
        $profession = $this->findProfession($professions, $professionSlug);
        $topic = $topics->findOneByProfessionAndSlug($profession, $topicSlug);

        if (null === $topic) {
            throw $this->createNotFoundException('Themenblock nicht gefunden.');
        }

        $lesson = $lessons->findOneByTopicAndSlug($topic, $lessonSlug);

        if (!$lesson instanceof Lesson || !$this->isGranted(LessonVoter::VIEW, $lesson)) {
            // Nicht veröffentlichte Lektionen verraten ihre Existenz nicht.
            throw $this->createNotFoundException('Lektion nicht gefunden.');
        }

        return $this->render('learn/lesson.html.twig', [
            'profession' => $profession,
            'topic' => $topic,
            'lesson' => $lesson,
        ]);
    }

    private function findProfession(ProfessionRepository $professions, string $slug): Profession
    {
        $profession = $professions->findOneBySlug($slug);

        if (null === $profession || !$profession->isActive()) {
            throw $this->createNotFoundException('Beruf nicht gefunden.');
        }

        return $profession;
    }
}
