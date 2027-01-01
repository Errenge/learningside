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
use App\Enum\ExerciseType;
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
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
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
            'exerciseSlug' => '[^/]+',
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
        [$profession, $topic, $lesson, $exercise] = $this->resolveExercise(
            $professionSlug,
            $topicSlug,
            $lessonSlug,
            $exerciseSlug,
            $professions,
            $topics,
            $lessons,
        );

        if (ExerciseType::Flashcard === $exercise->getType()) {
            return $this->render('learn/exercise.html.twig', [
                'profession' => $profession,
                'topic' => $topic,
                'lesson' => $lesson,
                'exercise' => $exercise,
                'form' => null,
                'attempt' => $this->findResultAttempt($request, $user, $exercise),
                'reveal' => '1' === $request->query->getString('reveal'),
            ]);
        }

        $form = $this->createForm(ExerciseAnswerType::class, null, ['exercise' => $exercise]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            if (ExerciseType::Freetext === $exercise->getType()) {
                $answer = \is_array($data) ? ($data['answerText'] ?? '') : '';
                $answerText = \is_string($answer) ? trim($answer) : '';
                $attempt = new Attempt($user, $exercise, ['kind' => Attempt::KIND_FREETEXT, 'text' => $answerText, 'selfAssessed' => false], 0);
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

        $resultAttempt = $this->findResultAttempt($request, $user, $exercise);

        return $this->render('learn/exercise.html.twig', [
            'profession' => $profession,
            'topic' => $topic,
            'lesson' => $lesson,
            'exercise' => $exercise,
            'form' => $form,
            'attempt' => $resultAttempt,
            'reveal' => false,
        ]);
    }

    #[Route(
        '/learn/{professionSlug}/{topicSlug}/{lessonSlug}/exercises/{exerciseSlug}/attempts/{attemptId}/assess',
        name: 'app_learn_exercise_assess',
        methods: ['POST'],
        requirements: [
            'professionSlug' => '[a-z0-9-]+',
            'topicSlug' => '[a-z0-9-]+',
            'lessonSlug' => '[a-z0-9-]+',
            'exerciseSlug' => '[^/]+',
            'attemptId' => '[0-9a-f-]{36}',
        ],
    )]
    public function assess(
        string $professionSlug,
        string $topicSlug,
        string $lessonSlug,
        string $exerciseSlug,
        string $attemptId,
        Request $request,
        #[CurrentUser] User $user,
        ProfessionRepository $professions,
        TopicRepository $topics,
        LessonRepository $lessons,
    ): Response {
        [$profession, $topic, $lesson, $exercise] = $this->resolveExercise(
            $professionSlug,
            $topicSlug,
            $lessonSlug,
            $exerciseSlug,
            $professions,
            $topics,
            $lessons,
        );

        if (ExerciseType::Freetext !== $exercise->getType()) {
            throw $this->createNotFoundException('Exercise not found.');
        }

        $attempt = $this->attempts->findOneByIdForUserAndExercise($attemptId, $user, $exercise);

        if (!$attempt instanceof Attempt) {
            throw $this->createNotFoundException('Attempt not found.');
        }

        if (!$attempt->isFreetext()) {
            throw $this->createNotFoundException('Attempt not found.');
        }

        if (!$this->isCsrfTokenValid('learn_exercise_assess_'.$attempt->getId()->toRfc4122(), $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        $correct = $request->request->getString('correct');

        if (!\in_array($correct, ['0', '1'], true)) {
            throw new BadRequestHttpException('Invalid self-assessment.');
        }

        if (!$attempt->isSelfAssessed()) {
            $attempt->selfAssess('1' === $correct);
            $this->entityManager->flush();
        }

        return $this->redirectToRoute('app_learn_exercise', [
            'professionSlug' => $profession->getSlug(),
            'topicSlug' => $topic->getSlug(),
            'lessonSlug' => $lesson->getSlug(),
            'exerciseSlug' => $exercise->getSlug(),
            'attempt' => $attempt->getId()->toRfc4122(),
        ]);
    }

    #[Route(
        '/learn/{professionSlug}/{topicSlug}/{lessonSlug}/exercises/{exerciseSlug}/flashcard/assess',
        name: 'app_learn_exercise_flashcard_assess',
        methods: ['POST'],
        requirements: [
            'professionSlug' => '[a-z0-9-]+',
            'topicSlug' => '[a-z0-9-]+',
            'lessonSlug' => '[a-z0-9-]+',
            'exerciseSlug' => '[^/]+',
        ],
    )]
    public function assessFlashcard(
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
        [$profession, $topic, $lesson, $exercise] = $this->resolveExercise(
            $professionSlug,
            $topicSlug,
            $lessonSlug,
            $exerciseSlug,
            $professions,
            $topics,
            $lessons,
        );

        if (ExerciseType::Flashcard !== $exercise->getType()) {
            throw $this->createNotFoundException('Exercise not found.');
        }

        if (!$this->isCsrfTokenValid('learn_flashcard_assess_'.$exercise->getId()->toRfc4122(), $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        $known = $request->request->getString('known');

        if (!\in_array($known, ['0', '1'], true)) {
            throw new BadRequestHttpException('Invalid flashcard assessment.');
        }

        $isKnown = '1' === $known;
        $attempt = new Attempt(
            $user,
            $exercise,
            ['kind' => Attempt::KIND_FLASHCARD, 'known' => $isKnown],
            $isKnown ? 100 : 0,
        );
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

    /**
     * @return array{Profession, Topic, Lesson, Exercise}
     */
    private function resolveExercise(
        string $professionSlug,
        string $topicSlug,
        string $lessonSlug,
        string $exerciseSlug,
        ProfessionRepository $professions,
        TopicRepository $topics,
        LessonRepository $lessons,
    ): array {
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

        return [$profession, $topic, $lesson, $exercise];
    }

    private function findResultAttempt(Request $request, User $user, Exercise $exercise): ?Attempt
    {
        $attemptId = $request->query->getString('attempt');

        if (!$request->isMethod('GET') || '' === $attemptId) {
            return null;
        }

        $attempt = $this->attempts->findOneByIdForUserAndExercise($attemptId, $user, $exercise);

        if ($attempt instanceof Attempt && $attempt->matchesExerciseType()) {
            return $attempt;
        }

        return null;
    }
}
