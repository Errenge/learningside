<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\RegistrationInput;
use App\Entity\User;
use App\Form\RegistrationFormType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Exception\ExpiredSignedUriException;
use Symfony\Component\HttpFoundation\Exception\SignedUriException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class RegistrationController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly UriSigner $uriSigner,
        private readonly MailerInterface $mailer,
        private readonly RateLimiterFactory $registrationLimiter,
        private readonly RateLimiterFactory $emailVerificationResendLimiter,
        #[Autowire('%app.mailer_from%')]
        private readonly string $mailerFrom,
        #[Autowire('%app.verification_link_lifetime%')]
        private readonly int $verificationLinkLifetime,
    ) {
    }

    #[Route('/registrieren', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request): Response
    {
        if ($this->getUser() instanceof User) {
            return $this->redirectToRoute('app_home');
        }

        $input = new RegistrationInput();
        $form = $this->createForm(RegistrationFormType::class, $input);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $limit = $this->registrationLimiter
                ->create($request->getClientIp() ?? 'unknown')
                ->consume();

            if (!$limit->isAccepted()) {
                throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()), 'Zu viele Registrierungsversuche. Bitte versuche es später erneut.');
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $user = new User($input->email, $input->displayName);
            $user->setPasswordHash($this->passwordHasher->hashPassword($user, $input->plainPassword));

            $this->entityManager->persist($user);
            $this->entityManager->flush();

            $this->sendVerificationEmail($user);

            return $this->redirectToRoute('app_registration_check_email');
        }

        return $this->render('registration/register.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/registrieren/email-pruefen', name: 'app_registration_check_email', methods: ['GET'])]
    public function checkEmail(): Response
    {
        return $this->render('registration/check_email.html.twig');
    }

    #[Route('/email/bestaetigen', name: 'app_verify_email', methods: ['GET'])]
    public function verifyEmail(Request $request, UserRepository $users): Response
    {
        try {
            $this->uriSigner->verify($request);
        } catch (SignedUriException $exception) {
            return $this->render('registration/verify_email_error.html.twig', [
                'reason' => $this->verificationErrorMessage($exception),
            ], new Response(null, Response::HTTP_FORBIDDEN));
        }

        $user = $users->findOneById($request->query->getString('id'));

        if (null === $user) {
            return $this->render('registration/verify_email_error.html.twig', [
                'reason' => 'Zu diesem Link wurde kein Benutzerkonto gefunden.',
            ], new Response(null, Response::HTTP_NOT_FOUND));
        }

        if (!$user->isEmailVerified()) {
            $user->markEmailVerified();
            $this->entityManager->flush();
            $this->addFlash('success', 'Deine E-Mail-Adresse wurde bestätigt. Du kannst dich jetzt anmelden.');
        } else {
            $this->addFlash('info', 'Deine E-Mail-Adresse war bereits bestätigt.');
        }

        return $this->redirectToRoute('app_login');
    }

    #[Route('/email/erneut-senden', name: 'app_resend_verification_email', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function resendVerificationEmail(Request $request, #[CurrentUser] User $user): Response
    {
        if ($user->isEmailVerified()) {
            $this->addFlash('info', 'Deine E-Mail-Adresse ist bereits bestätigt.');

            return $this->redirectToRoute('app_home');
        }

        if (!$this->isCsrfTokenValid('resend_verification_email', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Ungültiges CSRF-Token.');
        }

        $limit = $this->emailVerificationResendLimiter
            ->create($user->getId()->toRfc4122())
            ->consume();

        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()), 'Zu viele Anfragen. Bitte versuche es später erneut.');
        }

        $this->sendVerificationEmail($user);
        $this->addFlash('success', 'Wir haben dir eine neue Bestätigungs-Mail geschickt.');

        return $this->redirectToRoute('app_home');
    }

    private function sendVerificationEmail(User $user): void
    {
        $url = $this->urlGenerator->generate('app_verify_email', [
            'id' => $user->getId()->toRfc4122(),
        ], UrlGeneratorInterface::ABSOLUTE_URL);

        $signedUrl = $this->uriSigner->sign($url, new \DateInterval(\sprintf('PT%dS', $this->verificationLinkLifetime)));

        $email = (new TemplatedEmail())
            ->from(new Address($this->mailerFrom, 'LearningSide'))
            ->to($user->getEmail())
            ->subject('Bitte bestätige deine E-Mail-Adresse')
            ->htmlTemplate('email/verify_email.html.twig')
            ->textTemplate('email/verify_email.txt.twig')
            ->context([
                'user' => $user,
                'signedUrl' => $signedUrl,
                'lifetimeMinutes' => intdiv($this->verificationLinkLifetime, 60),
            ]);

        $this->mailer->send($email);
    }

    private function verificationErrorMessage(SignedUriException $exception): string
    {
        if ($exception instanceof ExpiredSignedUriException) {
            return 'Der Bestätigungslink ist abgelaufen. Melde dich an und fordere einen neuen Link an.';
        }

        return 'Der Bestätigungslink ist ungültig.';
    }
}
