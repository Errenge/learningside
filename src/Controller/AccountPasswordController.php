<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ChangePasswordInput;
use App\Entity\User;
use App\Form\ChangePasswordType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

final class AccountPasswordController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/account/password', name: 'app_account_password', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function changePassword(Request $request, #[CurrentUser] User $user): Response
    {
        $forced = $user->isPasswordChangeRequired();
        $input = new ChangePasswordInput();
        $form = $this->createForm(ChangePasswordType::class, $input, [
            'include_current_password' => !$forced,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $currentPasswordValid = true;

            if (!$forced) {
                if ('' === trim($input->currentPassword)) {
                    $currentPasswordValid = false;
                    $form->get('currentPassword')->addError(new FormError(
                        $this->translator->trans('account.password.current_blank'),
                    ));
                } elseif (!$this->passwordHasher->isPasswordValid($user, $input->currentPassword)) {
                    $currentPasswordValid = false;
                    $form->get('currentPassword')->addError(new FormError(
                        $this->translator->trans('account.password.current_invalid'),
                    ));
                }
            }

            if ($currentPasswordValid && $this->passwordHasher->isPasswordValid($user, $input->plainPassword)) {
                $form->get('plainPassword')->addError(new FormError(
                    $this->translator->trans('account.password.same_as_current'),
                ));
            } elseif ($currentPasswordValid) {
                $user->setPasswordHash($this->passwordHasher->hashPassword($user, $input->plainPassword));
                $user->clearPasswordChangeRequirement();
                $this->entityManager->flush();

                $this->addFlash('success', 'account.password.flash_changed');

                return $this->redirectToRoute('app_home');
            }
        }

        return $this->render('account/password.html.twig', [
            'form' => $form,
            'forced' => $forced,
        ]);
    }
}
