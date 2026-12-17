<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ProfessionInput;
use App\Entity\Profession;
use App\Entity\User;
use App\Form\ProfessionType;
use App\Repository\ProfessionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_MODERATOR)]
final class AdminProfessionController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProfessionRepository $professions,
    ) {
    }

    #[Route('/admin/professions', name: 'app_admin_profession_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/professions/index.html.twig', [
            'professions' => $this->professions->findAllForAdmin(),
        ]);
    }

    #[Route('/admin/professions/new', name: 'app_admin_profession_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $input = new ProfessionInput();
        $form = $this->createForm(ProfessionType::class, $input);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $slug = trim($input->slug);

            if ($this->professions->findOneBySlug($slug) instanceof Profession) {
                $this->addFlash('error', 'admin.error.profession_slug_taken');
            } else {
                $profession = new Profession($slug, trim($input->name));
                $profession->setDescription($this->normalizeOptionalString($input->description));
                $profession->setActive($input->active);

                $this->entityManager->persist($profession);
                $this->entityManager->flush();

                $this->addFlash('success', 'admin.flash.profession_created');

                return $this->redirectToRoute('app_admin_profession_index');
            }
        }

        return $this->render('admin/professions/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/admin/professions/{id}/edit', name: 'app_admin_profession_edit', methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request): Response
    {
        $profession = $this->professions->findOneById($id);

        if (!$profession instanceof Profession) {
            throw $this->createNotFoundException('Profession not found.');
        }

        $input = new ProfessionInput();
        $input->slug = $profession->getSlug();
        $input->name = $profession->getName();
        $input->description = $profession->getDescription();
        $input->active = $profession->isActive();

        $form = $this->createForm(ProfessionType::class, $input, ['lock_slug' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $profession->setName(trim($input->name));
            $profession->setDescription($this->normalizeOptionalString($input->description));
            $profession->setActive($input->active);

            $this->entityManager->flush();

            $this->addFlash('success', 'admin.flash.profession_updated');

            return $this->redirectToRoute('app_admin_profession_edit', ['id' => $profession->getId()->toRfc4122()]);
        }

        return $this->render('admin/professions/edit.html.twig', [
            'profession' => $profession,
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
