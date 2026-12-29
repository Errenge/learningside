<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ResetPasswordInput;
use App\Dto\ResetPasswordRequestInput;
use App\Entity\User;
use App\Form\ResetPasswordFormType;
use App\Form\ResetPasswordRequestFormType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\ResetPassword\Exception\ExpiredResetPasswordTokenException;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

final class ResetPasswordController extends AbstractController
{
    public function __construct(
        private readonly ResetPasswordHelperInterface $resetPasswordHelper,
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly MailerInterface $mailer,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly RateLimiterFactory $passwordResetRequestLimiter,
        private readonly TranslatorInterface $translator,
        #[Autowire('%app.mailer_from%')]
        private readonly string $mailerFrom,
    ) {
    }

    #[Route('/forgot-password', name: 'app_forgot_password_request', methods: ['GET', 'POST'])]
    public function request(Request $httpRequest): Response
    {
        $input = new ResetPasswordRequestInput();
        $form = $this->createForm(ResetPasswordRequestFormType::class, $input);
        $form->handleRequest($httpRequest);

        if ($form->isSubmitted()) {
            $limit = $this->passwordResetRequestLimiter
                ->create($httpRequest->getClientIp() ?? 'unknown')
                ->consume();

            if (!$limit->isAccepted()) {
                throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()), 'Too many password reset requests. Please try again later.');
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $this->sendResetEmail($input->email);

            return $this->redirectToRoute('app_check_email');
        }

        return $this->render('reset_password/request.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/forgot-password/check-email', name: 'app_check_email', methods: ['GET'])]
    public function checkEmail(): Response
    {
        return $this->render('reset_password/check_email.html.twig');
    }

    #[Route('/reset-password/{token}', name: 'app_reset_password', methods: ['GET', 'POST'])]
    public function reset(string $token, Request $httpRequest): Response
    {
        try {
            $user = $this->resetPasswordHelper->validateTokenAndFetchUser($token);
        } catch (ExpiredResetPasswordTokenException) {
            $this->addFlash('error', 'reset_password.token.expired');

            return $this->redirectToRoute('app_forgot_password_request');
        } catch (ResetPasswordExceptionInterface) {
            $this->addFlash('error', 'reset_password.token.invalid');

            return $this->redirectToRoute('app_forgot_password_request');
        }

        if (!$user instanceof User) {
            throw $this->createNotFoundException('The reset link does not belong to a user account.');
        }

        $input = new ResetPasswordInput();
        $form = $this->createForm(ResetPasswordFormType::class, $input);
        $form->handleRequest($httpRequest);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->resetPasswordHelper->removeResetRequest($token);
            $user->setPasswordHash($this->passwordHasher->hashPassword($user, $input->plainPassword));
            $this->entityManager->flush();

            $this->addFlash('success', 'reset_password.flash.changed');

            return $this->redirectToRoute('app_login');
        }

        return $this->render('reset_password/reset.html.twig', [
            'form' => $form,
        ]);
    }

    private function sendResetEmail(string $emailAddress): void
    {
        $user = $this->users->findOneByEmail($emailAddress);

        if (null === $user) {
            // Do not reveal whether an account exists (no user enumeration).
            return;
        }

        $recipientEmail = $user->getEmail();

        if (null === $recipientEmail) {
            // Managed accounts have no e-mail address and cannot use the self-service reset.
            return;
        }

        try {
            $resetToken = $this->resetPasswordHelper->generateResetToken($user);
        } catch (ResetPasswordExceptionInterface) {
            // Throttled by the bundle - the UI message stays deliberately generic.
            return;
        }

        $url = $this->urlGenerator->generate('app_reset_password', [
            'token' => $resetToken->getToken(),
        ], UrlGeneratorInterface::ABSOLUTE_URL);

        $email = (new TemplatedEmail())
            ->from(new Address($this->mailerFrom, 'LearningSide'))
            ->to($recipientEmail)
            ->subject($this->translator->trans('reset_password.email.subject'))
            ->htmlTemplate('reset_password/email.html.twig')
            ->textTemplate('reset_password/email.txt.twig')
            ->context([
                'user' => $user,
                'resetUrl' => $url,
                'lifetimeMinutes' => intdiv($this->resetPasswordHelper->getTokenLifetime(), 60),
            ]);

        $this->mailer->send($email);
    }
}
