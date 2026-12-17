<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\LessonCreateInput;
use App\Dto\LessonEditInput;
use App\Dto\RejectInput;
use App\Entity\Lesson;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Exception\InvalidContentTransitionException;
use App\Form\LessonCreateType;
use App\Form\LessonEditType;
use App\Form\RejectContentType;
use App\Repository\LessonRepository;
use App\Service\ContentWorkflow;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_MODERATOR)]
final class AdminLessonController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ContentWorkflow $workflow,
        private readonly LessonRepository $lessons,
    ) {
    }

    #[Route('/admin/lessons', name: 'app_admin_lesson_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $status = ContentStatus::tryFrom($request->query->getString('status'));

        return $this->render('admin/lessons/index.html.twig', [
            'lessons' => $this->lessons->findAllForAdmin($status),
            'status' => $status,
            'statuses' => ContentStatus::cases(),
        ]);
    }

    #[Route('/admin/lessons/new', name: 'app_admin_lesson_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentUser] User $user): Response
    {
        $input = new LessonCreateInput();
        $form = $this->createForm(LessonCreateType::class, $input);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $topic = $input->topic;

            if (!$topic instanceof Topic) {
                throw new \LogicException('A topic is required to create a lesson.');
            }

            $slug = trim($input->slug);

            if ($this->lessons->findOneByTopicAndSlug($topic, $slug) instanceof Lesson) {
                $this->addFlash('error', 'admin.error.lesson_slug_taken');
            } else {
                $lesson = new Lesson(
                    $topic,
                    $slug,
                    trim($input->title),
                    trim($input->bodyMarkdown),
                    ContentStatus::Draft,
                    ContentSource::Human,
                );
                $lesson->setSortOrder($input->sortOrder);
                $lesson->setCreatedBy($user);

                $this->entityManager->persist($lesson);
                $this->entityManager->flush();

                $this->addFlash('success', 'admin.flash.lesson_created');

                return $this->redirectToRoute('app_admin_lesson_edit', ['id' => $lesson->getId()->toRfc4122()]);
            }
        }

        return $this->render('admin/lessons/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/admin/lessons/{id}/edit', name: 'app_admin_lesson_edit', methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request, #[CurrentUser] User $user): Response
    {
        $lesson = $this->findLesson($id);

        $input = new LessonEditInput();
        $input->title = $lesson->getTitle();
        $input->bodyMarkdown = $lesson->getBodyMarkdown();
        $input->sortOrder = $lesson->getSortOrder();

        $editForm = $this->createForm(LessonEditType::class, $input);
        $rejectInput = new RejectInput();
        $rejectForm = $this->createForm(RejectContentType::class, $rejectInput);

        $editForm->handleRequest($request);
        $rejectForm->handleRequest($request);

        if ($rejectForm->isSubmitted()) {
            if ($rejectForm->isValid()) {
                try {
                    $this->workflow->reject($lesson, $user, $rejectInput->reason);
                } catch (InvalidContentTransitionException|\InvalidArgumentException) {
                    $this->addFlash('error', 'admin.workflow.invalid_transition');

                    return $this->redirectToRoute('app_admin_lesson_edit', ['id' => $lesson->getId()->toRfc4122()]);
                }

                $this->entityManager->flush();
                $this->addFlash('success', 'admin.flash.lesson_rejected');

                return $this->redirectToRoute('app_admin_lesson_edit', ['id' => $lesson->getId()->toRfc4122()]);
            }
        } elseif ($editForm->isSubmitted() && $editForm->isValid()) {
            $title = trim($input->title);
            $body = trim($input->bodyMarkdown);
            $wasPublished = ContentStatus::Published === $lesson->getStatus();
            $changed = $lesson->updateContent($title, $body);
            $lesson->setSortOrder($input->sortOrder);

            if ($changed && $wasPublished) {
                $this->workflow->requireReviewAfterChange($lesson);
                $this->addFlash('info', 'admin.flash.review_required');
            }

            $this->entityManager->flush();
            $this->addFlash('success', 'admin.flash.lesson_updated');

            return $this->redirectToRoute('app_admin_lesson_edit', ['id' => $lesson->getId()->toRfc4122()]);
        }

        return $this->render('admin/lessons/edit.html.twig', [
            'lesson' => $lesson,
            'editForm' => $editForm,
            'rejectForm' => $rejectForm,
        ]);
    }

    #[Route('/admin/lessons/{id}/submit', name: 'app_admin_lesson_submit', methods: ['POST'])]
    public function submit(string $id, Request $request): Response
    {
        $lesson = $this->findLesson($id);

        if (!$this->isCsrfTokenValid('admin_lesson_submit_'.$lesson->getId()->toRfc4122(), $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        try {
            $this->workflow->submitForReview($lesson);
        } catch (InvalidContentTransitionException) {
            $this->addFlash('error', 'admin.workflow.invalid_transition');

            return $this->redirectToRoute('app_admin_lesson_edit', ['id' => $lesson->getId()->toRfc4122()]);
        }

        $this->entityManager->flush();
        $this->addFlash('success', 'admin.flash.lesson_submitted');

        return $this->redirectToRoute('app_admin_lesson_edit', ['id' => $lesson->getId()->toRfc4122()]);
    }

    #[Route('/admin/lessons/{id}/publish', name: 'app_admin_lesson_publish', methods: ['POST'])]
    public function publish(string $id, Request $request, #[CurrentUser] User $user): Response
    {
        $lesson = $this->findLesson($id);

        if (!$this->isCsrfTokenValid('admin_lesson_publish_'.$lesson->getId()->toRfc4122(), $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        try {
            $this->workflow->publish($lesson, $user);
        } catch (InvalidContentTransitionException) {
            $this->addFlash('error', 'admin.workflow.invalid_transition');

            return $this->redirectToRoute('app_admin_lesson_edit', ['id' => $lesson->getId()->toRfc4122()]);
        }

        $this->entityManager->flush();
        $this->addFlash('success', 'admin.flash.lesson_published');

        return $this->redirectToRoute('app_admin_lesson_edit', ['id' => $lesson->getId()->toRfc4122()]);
    }

    private function findLesson(string $id): Lesson
    {
        $lesson = $this->lessons->findOneById($id);

        if (!$lesson instanceof Lesson) {
            throw $this->createNotFoundException('Lesson not found.');
        }

        return $lesson;
    }
}
