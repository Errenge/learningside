<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Attempt;
use App\Entity\Exercise;
use App\Entity\ExerciseOption;
use App\Entity\Lesson;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\User;
use App\Form\ExerciseAnswerType;
use App\Repository\AttemptRepository;
use App\Repository\ExerciseRepository;
use App\Repository\LessonRepository;
use App\Repository\ProfessionRepository;
use App\Repository\TopicRepository;
use App\Security\Voter\LessonVoter;
use App\Service\McScoringService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class ExerciseController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ExerciseRepository $exercises,
        private readonly AttemptRepository $attempts,
        private readonly McScoringService $scoring,
    ) {
    }

    #[Route(
        '/learn/{professionSlug}/{topicSlug}/{lessonSlug}/exercises/{exerciseSlug}',
        name: 'app_learn_exercise',
        methods: ['GET', 'POST'],
        requirements: [
            'professionSlug' => '[a-z0-9-]+',
            'topicSlug' => '[a-z0-9-]+',
            'lessonSlug' => '[a-z0-9-]+',
            'exerciseSlug' => '[a-z0-9-]+',
        ],
    )]
    public function show(
        string $professionSlug,
        string $topicSlug,
        string $lessonSlug,
        string $exerciseSlug,
        Request $request,
        #[CurrentUser] User $user,
        ProfessionRepository $professions,
        TopicRepository $topics,
        LessonRepository $lessons,
    ): Response {
        $profession = $professions->findOneBySlug($professionSlug);

        if (!$profession instanceof Profession || !$profession->isActive()) {
            throw $this->createNotFoundException('Profession not found.');
        }

        $topic = $topics->findOneByProfessionAndSlug($profession, $topicSlug);

        if (!$topic instanceof Topic) {
            throw $this->createNotFoundException('Topic not found.');
        }

        $lesson = $lessons->findOneByTopicAndSlug($topic, $lessonSlug);

        if (!$lesson instanceof Lesson || !$this->isGranted(LessonVoter::VIEW, $lesson)) {
            throw $this->createNotFoundException('Lesson not found.');
        }

        $exercise = $this->exercises->findOneByLessonAndSlug($lesson, $exerciseSlug);

        if (!$exercise instanceof Exercise || !$exercise->getStatus()->isPubliclyVisible()) {
            throw $this->createNotFoundException('Exercise not found.');
        }

        $form = $this->createForm(ExerciseAnswerType::class, null, ['exercise' => $exercise]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $selection = \is_array($data) ? ($data['selectedOptions'] ?? []) : [];
            $selectedIds = [];

            if (\is_array($selection)) {
                foreach ($selection as $value) {
                    if ($value instanceof ExerciseOption) {
                        $selectedIds[] = $value->getId()->toRfc4122();
                    } elseif (\is_string($value)) {
                        $selectedIds[] = $value;
                    }
                }
            } elseif ($selection instanceof ExerciseOption) {
                $selectedIds[] = $selection->getId()->toRfc4122();
            } elseif (\is_string($selection)) {
                $selectedIds[] = $selection;
            }

            $result = $this->scoring->score($exercise, $selectedIds);
            $attempt = new Attempt($user, $exercise, ['selectedOptionIds' => $selectedIds], $result->score);
            $this->entityManager->persist($attempt);
            $this->entityManager->flush();

            return $this->redirectToRoute('app_learn_exercise', [
                'professionSlug' => $profession->getSlug(),
                'topicSlug' => $topic->getSlug(),
                'lessonSlug' => $lesson->getSlug(),
                'exerciseSlug' => $exercise->getSlug(),
                'attempt' => $attempt->getId()->toRfc4122(),
            ]);
        }

        $resultAttempt = null;
        $attemptId = $request->query->getString('attempt');

        if ($request->isMethod('GET') && '' !== $attemptId) {
            $resultAttempt = $this->attempts->findOneByIdForUserAndExercise($attemptId, $user, $exercise);
        }

        return $this->render('learn/exercise.html.twig', [
            'profession' => $profession,
            'topic' => $topic,
            'lesson' => $lesson,
            'exercise' => $exercise,
            'form' => $form,
            'attempt' => $resultAttempt,
        ]);
    }
}
