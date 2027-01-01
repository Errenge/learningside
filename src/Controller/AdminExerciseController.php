<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ExerciseEditInput;
use App\Dto\ExerciseOptionInput;
use App\Dto\RejectInput;
use App\Entity\Exercise;
use App\Entity\ExerciseOption;
use App\Entity\ExerciseRevision;
use App\Entity\Lesson;
use App\Entity\Topic;
use App\Entity\Upload;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\ExerciseType;
use App\Enum\UploadStatus;
use App\Exception\InvalidContentTransitionException;
use App\Exception\InvalidUploadTransitionException;
use App\Form\ExerciseEditType;
use App\Form\RejectContentType;
use App\Repository\ExerciseRepository;
use App\Repository\ExerciseRevisionRepository;
use App\Repository\LessonRepository;
use App\Repository\UploadRepository;
use App\Service\ContentWorkflow;
use App\Service\ExerciseRevisionService;
use App\Service\UploadWorkflow;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted(User::ROLE_MODERATOR)]
final class AdminExerciseController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ExerciseRepository $exercises,
        private readonly ExerciseRevisionRepository $revisions,
        private readonly LessonRepository $lessons,
        private readonly UploadRepository $uploads,
        private readonly ExerciseRevisionService $revisionService,
        private readonly ContentWorkflow $workflow,
        private readonly UploadWorkflow $uploadWorkflow,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/admin/exercises', name: 'app_admin_exercise_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $status = ContentStatus::tryFrom($request->query->getString('status'));

        return $this->render('admin/exercises/index.html.twig', [
            'exercises' => $this->exercises->findAllForAdmin($status),
            'status' => $status,
            'statuses' => ContentStatus::cases(),
        ]);
    }

    #[Route('/admin/exercises/new', name: 'app_admin_exercise_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentUser] User $user): Response
    {
        $upload = $this->resolveUpload($request);

        if ($upload instanceof Upload && !$this->uploadWorkflow->canCreateExercise($upload)) {
            $this->addFlash('error', 'admin.error.upload_not_available');

            return $this->redirectToRoute('app_admin_upload_show', ['id' => $upload->getId()->toRfc4122()]);
        }

        $input = new ExerciseEditInput();
        $input->options = [new ExerciseOptionInput(), new ExerciseOptionInput()];

        if ($upload instanceof Upload && null !== $upload->getTopic()) {
            $input->topic = $upload->getTopic();
        }

        $form = $this->createForm(ExerciseEditType::class, $input, [
            'action' => $this->generateUrl('app_admin_exercise_new', $upload instanceof Upload ? ['upload' => $upload->getId()->toRfc4122()] : []),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $topic = $input->topic;

            if (!$topic instanceof Topic) {
                throw new \LogicException('A topic is required to create an exercise.');
            }

            if (!$this->lessonMatchesTopic($input->lesson, $topic)) {
                $form->get('lesson')->addError($this->formError('admin.error.exercise_lesson_topic'));
            } else {
                $slug = trim($input->slug);

                if ($this->exercises->findOneByTopicAndSlug($topic, $slug) instanceof Exercise) {
                    $form->get('slug')->addError($this->formError('admin.error.exercise_slug_taken'));
                } else {
                    $isMc = \in_array($input->type, [ExerciseType::McSingle, ExerciseType::McMultiple], true);
                    $isFreetext = ExerciseType::Freetext === $input->type;
                    $sampleSolution = $isFreetext ? trim($input->sampleSolutionMarkdown) : null;
                    $exercise = new Exercise(
                        $topic,
                        $slug,
                        $input->type,
                        $input->difficulty,
                        trim($input->questionMarkdown),
                        trim($input->explanationMarkdown),
                        ContentStatus::Draft,
                        ContentSource::Human,
                        $input->lesson,
                    );
                    $exercise->setSampleSolutionMarkdown($sampleSolution);
                    $exercise->syncOptions($isMc ? $this->normalizeOptions($input) : []);
                    $exercise->setCreatedBy($user);

                    if ($upload instanceof Upload) {
                        $exercise->setCreatedFromUpload($upload);

                        if (UploadStatus::New === $upload->getStatus()) {
                            $this->uploadWorkflow->startReview($upload, $user);
                        }
                    }

                    $this->entityManager->persist($exercise);
                    $this->revisionService->recordInitialRevision($exercise);
                    $this->entityManager->flush();
                    $this->addFlash('success', 'admin.flash.exercise_created');

                    return $this->redirectToRoute('app_admin_exercise_index');
                }
            }
        }

        return $this->render('admin/exercises/new.html.twig', [
            'form' => $form,
            'upload' => $upload,
        ]);
    }

    #[Route('/admin/exercises/{id}/edit', name: 'app_admin_exercise_edit', methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request, #[CurrentUser] User $user): Response
    {
        $exercise = $this->findExercise($id);
        $openRevision = $this->revisionService->findPendingRevision($exercise);
        $pendingRevision = ContentStatus::Published === $exercise->getStatus() ? $openRevision : null;

        $isPublished = ContentStatus::Published === $exercise->getStatus();
        $input = $this->createInput($exercise, $pendingRevision);
        $editForm = $this->createForm(ExerciseEditType::class, $input, [
            'lock_topic' => true,
            'lock_lesson' => false,
            'lesson_choices' => $this->lessons->findBy(
                ['topic' => $exercise->getTopic()],
                ['sortOrder' => 'ASC', 'title' => 'ASC'],
            ),
        ]);
        $rejectInput = new RejectInput();
        $rejectForm = $this->createForm(RejectContentType::class, $rejectInput);
        $editForm->handleRequest($request);
        $rejectForm->handleRequest($request);

        if ($rejectForm->isSubmitted()) {
            if ($rejectForm->isValid()) {
                $rejectingPendingChange = ContentStatus::Published === $exercise->getStatus() && null !== $openRevision;

                try {
                    if ($rejectingPendingChange) {
                        $this->workflow->rejectExerciseRevision($exercise, $openRevision, $user, $rejectInput->reason);
                    } else {
                        $this->workflow->rejectExercise($exercise, $user, $rejectInput->reason);
                        $this->revisionService->syncCurrentRevision($exercise);
                    }
                } catch (InvalidContentTransitionException|\InvalidArgumentException) {
                    $this->addFlash('error', 'admin.workflow.invalid_transition');

                    return $this->redirectToRoute('app_admin_exercise_edit', ['id' => $exercise->getId()->toRfc4122()]);
                }

                $this->entityManager->flush();
                $this->addFlash('success', $rejectingPendingChange ? 'admin.flash.exercise_change_rejected' : 'admin.flash.exercise_rejected');

                return $this->redirectToRoute('app_admin_exercise_edit', ['id' => $exercise->getId()->toRfc4122()]);
            }
        } elseif ($editForm->isSubmitted() && $editForm->isValid()) {
            $topic = $exercise->getTopic();

            if (!$this->lessonMatchesTopic($input->lesson, $topic)) {
                $editForm->get('lesson')->addError($this->formError('admin.error.exercise_lesson_topic'));
            } else {
                $slug = trim($input->slug);
                $existing = $this->exercises->findOneByTopicAndSlug($topic, $slug);

                if ($existing instanceof Exercise && !$existing->getId()->equals($exercise->getId())) {
                    $editForm->get('slug')->addError($this->formError('admin.error.exercise_slug_taken'));
                } else {
                    $isMc = \in_array($input->type, [ExerciseType::McSingle, ExerciseType::McMultiple], true);
                    $isFreetext = ExerciseType::Freetext === $input->type;
                    $options = $isMc ? $this->normalizeOptions($input) : [];
                    $sampleSolution = $isFreetext ? trim($input->sampleSolutionMarkdown) : null;
                    $question = trim($input->questionMarkdown);
                    $explanation = trim($input->explanationMarkdown);
                    $lessonChanged = !$this->sameLesson($exercise->getLesson(), $input->lesson);

                    if ($isPublished) {
                        $staged = null;
                        $stagingFailed = false;

                        try {
                            $staged = $this->revisionService->stagePublishedChange(
                                $exercise,
                                $slug,
                                $input->type,
                                $input->difficulty,
                                $question,
                                $explanation,
                                $options,
                                $exercise->getSource(),
                                $sampleSolution,
                            );
                        } catch (\InvalidArgumentException) {
                            $stagingFailed = true;
                            $editForm->get('slug')->addError($this->formError('admin.error.exercise_slug_taken'));
                        }

                        if (!$stagingFailed) {
                            if ($lessonChanged) {
                                $exercise->setLesson($input->lesson);
                            }

                            $this->entityManager->flush();

                            if (null !== $staged) {
                                $this->addFlash('success', 'admin.flash.exercise_change_staged');
                            } elseif ($lessonChanged) {
                                $this->addFlash('success', 'admin.flash.exercise_lesson_updated');
                            } elseif (null !== $this->revisionService->findPendingRevision($exercise)) {
                                $this->addFlash('info', 'admin.flash.exercise_no_changes');
                            } elseif (null !== $pendingRevision) {
                                $this->addFlash('info', 'admin.flash.exercise_change_cancelled');
                            } else {
                                $this->addFlash('info', 'admin.flash.exercise_no_changes');
                            }

                            return $this->redirectToRoute('app_admin_exercise_edit', ['id' => $exercise->getId()->toRfc4122()]);
                        }
                    } else {
                        $exercise->setSlug($slug);
                        $exercise->setLesson($input->lesson);
                        $exercise->updateContent($question, $explanation, $input->difficulty, $input->type, $sampleSolution);
                        $exercise->syncOptions($options);
                        $this->revisionService->syncCurrentRevision($exercise);
                        $this->entityManager->flush();
                        $this->addFlash('success', 'admin.flash.exercise_updated');

                        return $this->redirectToRoute('app_admin_exercise_edit', ['id' => $exercise->getId()->toRfc4122()]);
                    }
                }
            }
        }

        return $this->render('admin/exercises/edit.html.twig', [
            'exercise' => $exercise,
            'pendingRevision' => $pendingRevision,
            'editForm' => $editForm,
            'rejectForm' => $rejectForm,
        ]);
    }

    #[Route('/admin/exercises/{id}/history', name: 'app_admin_exercise_history', methods: ['GET'])]
    public function history(string $id): Response
    {
        $exercise = $this->findExercise($id);

        return $this->render('admin/exercises/history.html.twig', [
            'exercise' => $exercise,
            'currentPublishedVersion' => $this->revisions->findLatestPublishedForExercise($exercise)?->getVersionNumber(),
            'revisions' => $this->revisions->findHistory($exercise),
            'derivedExercises' => $this->exercises->findDerivedFrom($exercise),
        ]);
    }

    #[Route('/admin/exercises/{id}/submit', name: 'app_admin_exercise_submit', methods: ['POST'])]
    public function submit(string $id, Request $request): Response
    {
        $exercise = $this->findExercise($id);

        if (!$this->isCsrfTokenValid('admin_exercise_submit_'.$exercise->getId()->toRfc4122(), $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        try {
            $this->workflow->submitExerciseForReview($exercise);
            $this->revisionService->syncCurrentRevision($exercise);
        } catch (InvalidContentTransitionException) {
            $this->addFlash('error', 'admin.workflow.invalid_transition');

            return $this->redirectToRoute('app_admin_exercise_edit', ['id' => $exercise->getId()->toRfc4122()]);
        }

        $this->entityManager->flush();
        $this->addFlash('success', 'admin.flash.exercise_submitted');

        return $this->redirectToRoute('app_admin_exercise_edit', ['id' => $exercise->getId()->toRfc4122()]);
    }

    #[Route('/admin/exercises/{id}/publish', name: 'app_admin_exercise_publish', methods: ['POST'])]
    public function publish(string $id, Request $request, #[CurrentUser] User $user): Response
    {
        $exercise = $this->findExercise($id);

        if (!$this->isCsrfTokenValid('admin_exercise_publish_'.$exercise->getId()->toRfc4122(), $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        try {
            $pending = $this->revisionService->findPendingRevision($exercise);

            if (null !== $pending) {
                try {
                    $this->revisionService->assertRevisionSlugAvailable($pending);
                } catch (\InvalidArgumentException) {
                    $this->addFlash('error', 'admin.error.exercise_slug_taken');

                    return $this->redirectToRoute('app_admin_exercise_edit', ['id' => $exercise->getId()->toRfc4122()]);
                }

                $this->workflow->publishExerciseRevision($exercise, $pending, $user);
            } else {
                $this->workflow->publishExercise($exercise, $user);
                $this->revisionService->ensurePublishedRevision($exercise);
            }

            $upload = $exercise->getCreatedFromUpload();

            if (null !== $upload) {
                $this->uploadWorkflow->markConverted($upload);
            }
        } catch (InvalidUploadTransitionException) {
            $this->addFlash('error', 'admin.error.upload_not_convertible');

            return $this->redirectToRoute('app_admin_exercise_edit', ['id' => $exercise->getId()->toRfc4122()]);
        } catch (InvalidContentTransitionException) {
            $this->addFlash('error', 'admin.workflow.invalid_transition');

            return $this->redirectToRoute('app_admin_exercise_edit', ['id' => $exercise->getId()->toRfc4122()]);
        }

        $this->entityManager->flush();
        $this->addFlash('success', 'admin.flash.exercise_published');

        return $this->redirectToRoute('app_admin_exercise_edit', ['id' => $exercise->getId()->toRfc4122()]);
    }

    #[Route('/admin/exercises/{id}/revert/{version}', name: 'app_admin_exercise_revert', methods: ['POST'], requirements: ['version' => '\d+'])]
    public function revert(string $id, int $version, Request $request): Response
    {
        $exercise = $this->findExercise($id);

        if (!$this->isCsrfTokenValid('admin_exercise_revert_'.$exercise->getId()->toRfc4122().'_'.$version, $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        if (ContentStatus::Published !== $exercise->getStatus()) {
            $this->addFlash('error', 'admin.error.exercise_revert_invalid');

            return $this->redirectToRoute('app_admin_exercise_history', ['id' => $exercise->getId()->toRfc4122()]);
        }

        $source = $this->revisions->findOneByExerciseAndVersion($exercise, $version);

        if (null === $source) {
            $this->addFlash('error', 'admin.error.exercise_revision_not_found');

            return $this->redirectToRoute('app_admin_exercise_history', ['id' => $exercise->getId()->toRfc4122()]);
        }

        try {
            $this->revisionService->stageRevert($exercise, $source);
        } catch (\InvalidArgumentException) {
            $this->addFlash('error', 'admin.error.exercise_revert_invalid');

            return $this->redirectToRoute('app_admin_exercise_history', ['id' => $exercise->getId()->toRfc4122()]);
        }

        $this->entityManager->flush();
        $this->addFlash('success', 'admin.flash.exercise_revert_staged');

        return $this->redirectToRoute('app_admin_exercise_history', ['id' => $exercise->getId()->toRfc4122()]);
    }

    #[Route('/admin/exercises/{id}/promote', name: 'app_admin_exercise_promote', methods: ['POST'])]
    public function promote(string $id, Request $request, #[CurrentUser] User $user): Response
    {
        $exercise = $this->findExercise($id);

        if (!$this->isCsrfTokenValid('admin_exercise_promote_'.$exercise->getId()->toRfc4122(), $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        $pending = $this->revisionService->findPendingRevision($exercise);

        if (ContentStatus::Published !== $exercise->getStatus() || null === $pending) {
            $this->addFlash('error', 'admin.workflow.invalid_transition');

            return $this->redirectToRoute('app_admin_exercise_edit', ['id' => $exercise->getId()->toRfc4122()]);
        }

        $newSlug = trim($request->request->getString('new_slug'));

        if ('' === $newSlug || mb_strlen($newSlug) > 120 || 1 !== preg_match('/^[a-z0-9äöüß][a-z0-9äöüß-]*$/u', $newSlug)) {
            $this->addFlash('error', 'admin.error.exercise_slug_invalid');

            return $this->redirectToRoute('app_admin_exercise_edit', ['id' => $exercise->getId()->toRfc4122()]);
        }

        try {
            $newExercise = $this->revisionService->createNewExerciseFromRevision(
                $pending,
                $newSlug,
                $user,
            );
        } catch (\InvalidArgumentException) {
            $this->addFlash('error', 'admin.error.exercise_slug_taken');

            return $this->redirectToRoute('app_admin_exercise_edit', ['id' => $exercise->getId()->toRfc4122()]);
        }

        $this->entityManager->flush();
        $this->addFlash('success', 'admin.flash.exercise_promoted');

        return $this->redirectToRoute('app_admin_exercise_edit', ['id' => $newExercise->getId()->toRfc4122()]);
    }

    private function formError(string $messageKey): FormError
    {
        return new FormError($this->translator->trans($messageKey, [], 'messages'));
    }

    private function findExercise(string $id): Exercise
    {
        $exercise = $this->exercises->findOneById($id);

        if (!$exercise instanceof Exercise) {
            throw $this->createNotFoundException('Exercise not found.');
        }

        return $exercise;
    }

    private function resolveUpload(Request $request): ?Upload
    {
        $uploadId = $request->query->getString('upload');

        if ('' === $uploadId) {
            return null;
        }

        $upload = $this->uploads->findOneById($uploadId);

        if (!$upload instanceof Upload) {
            throw $this->createNotFoundException('Upload not found.');
        }

        return $upload;
    }

    private function lessonMatchesTopic(?Lesson $lesson, Topic $topic): bool
    {
        return null === $lesson || $lesson->getTopic()->getId()->equals($topic->getId());
    }

    private function sameLesson(?Lesson $left, ?Lesson $right): bool
    {
        if (null === $left || null === $right) {
            return $left === $right;
        }

        return $left->getId()->equals($right->getId());
    }

    /**
     * @return list<array{text: string, isCorrect: bool}>
     */
    private function normalizeOptions(ExerciseEditInput $input): array
    {
        $options = [];

        foreach ($input->options as $option) {
            $options[] = ['text' => trim($option->text), 'isCorrect' => $option->isCorrect];
        }

        return $options;
    }

    private function createInput(Exercise $exercise, ?ExerciseRevision $pending): ExerciseEditInput
    {
        $input = new ExerciseEditInput();
        $input->topic = $exercise->getTopic();
        $input->lesson = $exercise->getLesson();

        if (null !== $pending) {
            $input->slug = $pending->getSlug();
            $input->type = $pending->getType();
            $input->difficulty = $pending->getDifficulty();
            $input->questionMarkdown = $pending->getQuestionMarkdown();
            $input->explanationMarkdown = $pending->getExplanationMarkdown();
            $input->sampleSolutionMarkdown = $pending->getSampleSolutionMarkdown() ?? '';

            foreach ($this->sortOptions($pending->getOptions()) as $option) {
                $optionInput = new ExerciseOptionInput();
                $optionInput->text = $option['text'];
                $optionInput->isCorrect = $option['isCorrect'];
                $input->options[] = $optionInput;
            }

            return $input;
        }

        $input->slug = $exercise->getSlug();
        $input->type = $exercise->getType();
        $input->difficulty = $exercise->getDifficulty();
        $input->questionMarkdown = $exercise->getQuestionMarkdown();
        $input->explanationMarkdown = $exercise->getExplanationMarkdown();
        $input->sampleSolutionMarkdown = $exercise->getSampleSolutionMarkdown() ?? '';

        foreach ($this->sortOptions(array_map(
            static fn (ExerciseOption $option): array => [
                'text' => $option->getText(),
                'isCorrect' => $option->isCorrect(),
                'sortOrder' => $option->getSortOrder(),
            ],
            array_values($exercise->getOptions()->toArray()),
        )) as $option) {
            $optionInput = new ExerciseOptionInput();
            $optionInput->text = $option['text'];
            $optionInput->isCorrect = $option['isCorrect'];
            $input->options[] = $optionInput;
        }

        return $input;
    }

    /**
     * @param list<array{text: string, isCorrect: bool, sortOrder: int}> $options
     *
     * @return list<array{text: string, isCorrect: bool, sortOrder: int}>
     */
    private function sortOptions(array $options): array
    {
        usort($options, static fn (array $left, array $right): int => $left['sortOrder'] <=> $right['sortOrder']);

        return $options;
    }
}
