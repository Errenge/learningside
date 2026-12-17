<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\FactCreateInput;
use App\Dto\FactEditInput;
use App\Dto\RejectInput;
use App\Entity\DailyFact;
use App\Entity\User;
use App\Enum\ContentStatus;
use App\Exception\InvalidContentTransitionException;
use App\Form\FactCreateType;
use App\Form\FactEditType;
use App\Form\RejectContentType;
use App\Repository\DailyFactRepository;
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
final class AdminFactController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ContentWorkflow $workflow,
        private readonly DailyFactRepository $facts,
    ) {
    }

    #[Route('/admin/facts', name: 'app_admin_fact_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $status = ContentStatus::tryFrom($request->query->getString('status'));

        return $this->render('admin/facts/index.html.twig', [
            'facts' => $this->facts->findAllForAdmin($status),
            'status' => $status,
            'statuses' => ContentStatus::cases(),
        ]);
    }

    #[Route('/admin/facts/new', name: 'app_admin_fact_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentUser] User $user): Response
    {
        $input = new FactCreateInput();
        $form = $this->createForm(FactCreateType::class, $input);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $key = trim($input->key);

            if ($this->facts->findOneByKey($key) instanceof DailyFact) {
                $this->addFlash('error', 'admin.error.fact_key_taken');
            } else {
                $fact = new DailyFact(
                    $key,
                    trim($input->text),
                    trim($input->source),
                    $input->origin,
                    ContentStatus::Draft,
                );
                $fact->setSourceUrl($this->normalizeOptionalString($input->sourceUrl));
                $fact->setProfession($input->profession);
                $fact->setActive($input->active);
                $fact->setCreatedBy($user);

                $this->entityManager->persist($fact);
                $this->entityManager->flush();

                $this->addFlash('success', 'admin.flash.fact_created');

                return $this->redirectToRoute('app_admin_fact_edit', ['id' => $fact->getId()->toRfc4122()]);
            }
        }

        return $this->render('admin/facts/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/admin/facts/{id}/edit', name: 'app_admin_fact_edit', methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request, #[CurrentUser] User $user): Response
    {
        $fact = $this->findFact($id);

        $input = new FactEditInput();
        $input->text = $fact->getText();
        $input->source = $fact->getSource();
        $input->sourceUrl = $fact->getSourceUrl();
        $input->origin = $fact->getOrigin();
        $input->active = $fact->isActive();

        $editForm = $this->createForm(FactEditType::class, $input);
        $rejectInput = new RejectInput();
        $rejectForm = $this->createForm(RejectContentType::class, $rejectInput);

        $editForm->handleRequest($request);
        $rejectForm->handleRequest($request);

        if ($rejectForm->isSubmitted()) {
            if ($rejectForm->isValid()) {
                try {
                    $this->workflow->rejectFact($fact, $user, $rejectInput->reason);
                } catch (InvalidContentTransitionException|\InvalidArgumentException) {
                    $this->addFlash('error', 'admin.workflow.invalid_transition');

                    return $this->redirectToRoute('app_admin_fact_edit', ['id' => $fact->getId()->toRfc4122()]);
                }

                $this->entityManager->flush();
                $this->addFlash('success', 'admin.flash.fact_rejected');

                return $this->redirectToRoute('app_admin_fact_edit', ['id' => $fact->getId()->toRfc4122()]);
            }
        } elseif ($editForm->isSubmitted() && $editForm->isValid()) {
            $text = trim($input->text);
            $source = trim($input->source);
            $sourceUrl = $this->normalizeOptionalString($input->sourceUrl);
            $wasPublished = ContentStatus::Published === $fact->getStatus();
            $contentChanged = $fact->getText() !== $text
                || $fact->getSource() !== $source
                || $fact->getSourceUrl() !== $sourceUrl
                || $fact->getOrigin() !== $input->origin;

            $fact->setText($text);
            $fact->setSource($source);
            $fact->setSourceUrl($sourceUrl);
            $fact->setOrigin($input->origin);
            $fact->setActive($input->active);

            if ($contentChanged && $wasPublished) {
                $this->workflow->requireFactReviewAfterChange($fact);
                $this->addFlash('info', 'admin.flash.review_required');
            }

            $this->entityManager->flush();
            $this->addFlash('success', 'admin.flash.fact_updated');

            return $this->redirectToRoute('app_admin_fact_edit', ['id' => $fact->getId()->toRfc4122()]);
        }

        return $this->render('admin/facts/edit.html.twig', [
            'fact' => $fact,
            'editForm' => $editForm,
            'rejectForm' => $rejectForm,
        ]);
    }

    #[Route('/admin/facts/{id}/submit', name: 'app_admin_fact_submit', methods: ['POST'])]
    public function submit(string $id, Request $request): Response
    {
        $fact = $this->findFact($id);

        if (!$this->isCsrfTokenValid('admin_fact_submit_'.$fact->getId()->toRfc4122(), $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        try {
            $this->workflow->submitFactForReview($fact);
        } catch (InvalidContentTransitionException) {
            $this->addFlash('error', 'admin.workflow.invalid_transition');

            return $this->redirectToRoute('app_admin_fact_edit', ['id' => $fact->getId()->toRfc4122()]);
        }

        $this->entityManager->flush();
        $this->addFlash('success', 'admin.flash.fact_submitted');

        return $this->redirectToRoute('app_admin_fact_edit', ['id' => $fact->getId()->toRfc4122()]);
    }

    #[Route('/admin/facts/{id}/publish', name: 'app_admin_fact_publish', methods: ['POST'])]
    public function publish(string $id, Request $request, #[CurrentUser] User $user): Response
    {
        $fact = $this->findFact($id);

        if (!$this->isCsrfTokenValid('admin_fact_publish_'.$fact->getId()->toRfc4122(), $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        try {
            $this->workflow->publishFact($fact, $user);
        } catch (InvalidContentTransitionException) {
            $this->addFlash('error', 'admin.workflow.invalid_transition');

            return $this->redirectToRoute('app_admin_fact_edit', ['id' => $fact->getId()->toRfc4122()]);
        }

        $this->entityManager->flush();
        $this->addFlash('success', 'admin.flash.fact_published');

        return $this->redirectToRoute('app_admin_fact_edit', ['id' => $fact->getId()->toRfc4122()]);
    }

    private function findFact(string $id): DailyFact
    {
        $fact = $this->facts->findOneById($id);

        if (!$fact instanceof DailyFact) {
            throw $this->createNotFoundException('Fact not found.');
        }

        return $fact;
    }

    private function normalizeOptionalString(?string $value): ?string
    {
        if (null === $value) {
            return null;
        }

        $value = trim($value);

        return '' === $value ? null : $value;
    }
}
