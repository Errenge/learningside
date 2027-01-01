<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\RejectInput;
use App\Dto\UploadCategorizeInput;
use App\Entity\Upload;
use App\Entity\User;
use App\Enum\UploadStatus;
use App\Exception\InvalidUploadAssignmentException;
use App\Exception\InvalidUploadTransitionException;
use App\Form\RejectContentType;
use App\Form\UploadCategorizeType;
use App\Repository\ExerciseRepository;
use App\Repository\ProfessionRepository;
use App\Repository\TopicRepository;
use App\Repository\UploadRepository;
use App\Repository\UserRepository;
use App\Service\UploadWorkflow;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted(new Expression("is_granted('ROLE_MODERATOR') or is_granted('ROLE_GROUP_MANAGER')"))]
final class AdminUploadController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UploadRepository $uploads,
        private readonly UploadWorkflow $workflow,
        private readonly ExerciseRepository $exercises,
        private readonly ProfessionRepository $professions,
        private readonly TopicRepository $topics,
        private readonly UserRepository $users,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/admin/uploads', name: 'app_admin_upload_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $status = UploadStatus::tryFrom($request->query->getString('status'));

        return $this->render('admin/uploads/index.html.twig', [
            'uploads' => $this->uploads->findForReview($status),
            'status' => $status,
            'statuses' => UploadStatus::cases(),
        ]);
    }

    #[Route('/admin/uploads/{id}', name: 'app_admin_upload_show', methods: ['GET', 'POST'])]
    public function show(string $id, Request $request): Response
    {
        $upload = $this->findUpload($id);

        $staffChoices = $this->users->findActiveStaff();
        $currentAssignee = $upload->getAssignedTo();

        if (null !== $currentAssignee && !$this->containsUser($staffChoices, $currentAssignee)) {
            $staffChoices[] = $currentAssignee;
            usort($staffChoices, static fn (User $left, User $right): int => strcasecmp($left->getDisplayName(), $right->getDisplayName()));
        }

        $categorizeInput = new UploadCategorizeInput();
        $categorizeInput->profession = $upload->getProfession();
        $categorizeInput->topic = $upload->getTopic();
        $categorizeInput->assignedTo = $upload->getAssignedTo();
        $categorizeForm = $this->createForm(UploadCategorizeType::class, $categorizeInput, [
            'profession_choices' => $this->professions->findAllForAdmin(),
            'topic_choices' => $this->topics->findAllForAdmin(),
            'staff_choices' => $staffChoices,
        ]);
        $rejectInput = new RejectInput();
        $rejectForm = $this->createForm(RejectContentType::class, $rejectInput);
        $categorizeForm->handleRequest($request);
        $rejectForm->handleRequest($request);

        if ($rejectForm->isSubmitted()) {
            if ($rejectForm->isValid()) {
                try {
                    $this->workflow->reject($upload, $rejectInput->reason);
                    $this->entityManager->flush();
                    $this->addFlash('success', 'admin.uploads.flash.rejected');

                    return $this->redirectToRoute('app_admin_upload_show', ['id' => $upload->getId()->toRfc4122()]);
                } catch (InvalidUploadTransitionException) {
                    $this->addFlash('error', 'admin.workflow.invalid_transition');

                    return $this->redirectToRoute('app_admin_upload_show', ['id' => $upload->getId()->toRfc4122()]);
                }
            }
        } elseif ($categorizeForm->isSubmitted() && $categorizeForm->isValid()) {
            try {
                $this->workflow->updateCategorization(
                    $upload,
                    $categorizeInput->profession,
                    $categorizeInput->topic,
                    $categorizeInput->assignedTo,
                );
                $this->entityManager->flush();
                $this->addFlash('success', 'admin.uploads.flash.categorization_saved');

                return $this->redirectToRoute('app_admin_upload_show', ['id' => $upload->getId()->toRfc4122()]);
            } catch (InvalidUploadAssignmentException $exception) {
                $categorizeForm->get($exception->getField())->addError($this->formError($exception->getMessageKey()));
            }
        }

        return $this->render('admin/uploads/show.html.twig', [
            'upload' => $upload,
            'categorizeForm' => $categorizeForm,
            'rejectForm' => $rejectForm,
            'linkedExercises' => $this->isGranted(User::ROLE_MODERATOR) ? $this->exercises->findByCreatedFromUpload($upload) : [],
            'canCreateExercise' => $this->workflow->canCreateExercise($upload),
        ]);
    }

    #[Route('/admin/uploads/{id}/start-review', name: 'app_admin_upload_start_review', methods: ['POST'])]
    public function startReview(string $id, Request $request, #[CurrentUser] User $user): Response
    {
        $upload = $this->findUpload($id);

        if (!$this->isCsrfTokenValid('admin_upload_start_'.$upload->getId()->toRfc4122(), $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        try {
            $this->workflow->startReview($upload, $user);
        } catch (InvalidUploadTransitionException) {
            $this->addFlash('error', 'admin.workflow.invalid_transition');

            return $this->redirectToRoute('app_admin_upload_show', ['id' => $upload->getId()->toRfc4122()]);
        }

        $this->entityManager->flush();
        $this->addFlash('success', 'admin.uploads.flash.review_started');

        return $this->redirectToRoute('app_admin_upload_show', ['id' => $upload->getId()->toRfc4122()]);
    }

    #[Route('/admin/uploads/{id}/archive', name: 'app_admin_upload_archive', methods: ['POST'])]
    public function archive(string $id, Request $request): Response
    {
        $upload = $this->findUpload($id);

        if (!$this->isCsrfTokenValid('admin_upload_archive_'.$upload->getId()->toRfc4122(), $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        try {
            $this->workflow->archive($upload);
        } catch (InvalidUploadTransitionException) {
            $this->addFlash('error', 'admin.workflow.invalid_transition');

            return $this->redirectToRoute('app_admin_upload_show', ['id' => $upload->getId()->toRfc4122()]);
        }

        $this->entityManager->flush();
        $this->addFlash('success', 'admin.uploads.flash.archived');

        return $this->redirectToRoute('app_admin_upload_show', ['id' => $upload->getId()->toRfc4122()]);
    }

    private function findUpload(string $id): Upload
    {
        $upload = $this->uploads->findOneById($id);

        if (!$upload instanceof Upload) {
            throw $this->createNotFoundException('Upload not found.');
        }

        return $upload;
    }

    /**
     * @param list<User> $users
     */
    private function containsUser(array $users, User $user): bool
    {
        foreach ($users as $candidate) {
            if ($candidate->getId()->equals($user->getId())) {
                return true;
            }
        }

        return false;
    }

    private function formError(string $messageKey): FormError
    {
        return new FormError($this->translator->trans($messageKey, [], 'messages'));
    }
}
