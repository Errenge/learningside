<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\TopicInput;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\User;
use App\Form\TopicType;
use App\Repository\TopicRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_MODERATOR)]
final class AdminTopicController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TopicRepository $topics,
    ) {
    }

    #[Route('/admin/topics', name: 'app_admin_topic_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/topics/index.html.twig', [
            'topics' => $this->topics->findAllForAdmin(),
        ]);
    }

    #[Route('/admin/topics/new', name: 'app_admin_topic_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $input = new TopicInput();
        $form = $this->createForm(TopicType::class, $input);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $profession = $input->profession;

            if (!$profession instanceof Profession) {
                throw new \LogicException('A profession is required to create a topic.');
            }

            $slug = trim($input->slug);

            if ($this->topics->findOneByProfessionAndSlug($profession, $slug) instanceof Topic) {
                $this->addFlash('error', 'admin.error.topic_slug_taken');
            } else {
                $topic = new Topic($profession, $input->area, $slug, trim($input->title));
                $topic->setDescription($this->normalizeOptionalString($input->description));
                $topic->setLfNumber($input->lfNumber);
                $topic->setSortOrder($input->sortOrder);

                $this->entityManager->persist($topic);
                $this->entityManager->flush();

                $this->addFlash('success', 'admin.flash.topic_created');

                return $this->redirectToRoute('app_admin_topic_edit', ['id' => $topic->getId()->toRfc4122()]);
            }
        }

        return $this->render('admin/topics/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/admin/topics/{id}/edit', name: 'app_admin_topic_edit', methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request): Response
    {
        $topic = $this->topics->findOneById($id);

        if (!$topic instanceof Topic) {
            throw $this->createNotFoundException('Topic not found.');
        }

        $input = new TopicInput();
        $input->profession = $topic->getProfession();
        $input->area = $topic->getArea();
        $input->slug = $topic->getSlug();
        $input->title = $topic->getTitle();
        $input->description = $topic->getDescription();
        $input->lfNumber = $topic->getLfNumber();
        $input->sortOrder = $topic->getSortOrder();

        $form = $this->createForm(TopicType::class, $input, ['lock_identity' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $topic->setArea($input->area);
            $topic->setTitle(trim($input->title));
            $topic->setDescription($this->normalizeOptionalString($input->description));
            $topic->setLfNumber($input->lfNumber);
            $topic->setSortOrder($input->sortOrder);

            $this->entityManager->flush();

            $this->addFlash('success', 'admin.flash.topic_updated');

            return $this->redirectToRoute('app_admin_topic_edit', ['id' => $topic->getId()->toRfc4122()]);
        }

        return $this->render('admin/topics/edit.html.twig', [
            'topic' => $topic,
            'form' => $form,
        ]);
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
