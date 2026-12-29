<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CredentialsEmailInput;
use App\Dto\ManagedAccountCreateInput;
use App\Dto\ManagedAccountEditInput;
use App\Dto\ManagedCredentials;
use App\Entity\LearningGroup;
use App\Entity\User;
use App\Form\ManagedAccountCreateType;
use App\Form\ManagedAccountEditType;
use App\Repository\LearningGroupRepository;
use App\Repository\UserRepository;
use App\Security\Voter\LearningGroupVoter;
use App\Security\Voter\ManagedAccountVoter;
use App\Service\ManagedAccountService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted(User::ROLE_GROUP_MANAGER)]
final class ManagedAccountController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LearningGroupRepository $groups,
        private readonly UserRepository $users,
        private readonly ManagedAccountService $accounts,
        private readonly MailerInterface $mailer,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TranslatorInterface $translator,
        private readonly ValidatorInterface $validator,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly RateLimiterFactory $credentialsEmailLimiter,
        #[Autowire('%app.mailer_from%')]
        private readonly string $mailerFrom,
    ) {
    }

    #[Route('/groups/accounts/new', name: 'app_group_account_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentUser] User $user): Response
    {
        $input = new ManagedAccountCreateInput();
        $prefillGroup = $request->query->getString('group');

        if ('' !== $prefillGroup) {
            foreach ($this->groups->findOwnedBy($user, true) as $group) {
                if ($group->getId()->toRfc4122() === $prefillGroup) {
                    $input->learningGroup = $group;
                    break;
                }
            }

            if (!$input->learningGroup instanceof LearningGroup) {
                throw $this->createNotFoundException('Group not found.');
            }
        }

        $form = $this->createForm(ManagedAccountCreateType::class, $input, [
            'groups' => $this->groups->findOwnedBy($user, true),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $credentials = $this->accounts->create($user, $input->displayName, $input->learningGroup);

            return $this->renderCredentials($credentials, 'created', $input->learningGroup);
        }

        return $this->render('groups/account_new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/groups/credentials/email', name: 'app_group_credentials_email', methods: ['POST'])]
    public function sendCredentialsEmail(Request $request, #[CurrentUser] User $user): Response
    {
        if (!$this->isCsrfTokenValid('credentials_email', $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        $account = $this->findManagedAccount($request->request->getString('accountId'));
        $this->denyAccessUnlessGranted(ManagedAccountVoter::MANAGE, $account);

        $password = $request->request->getString('password');
        $mode = 'reset' === $request->request->getString('mode') ? 'reset' : 'created';

        if ('' === $password || !$this->passwordHasher->isPasswordValid($account, $password)) {
            $this->addFlash('error', 'groups.credentials.email_stale');

            return $this->redirectAfterAccount($account);
        }

        $credentials = new ManagedCredentials(
            $account->getId()->toRfc4122(),
            $account->getDisplayName(),
            $account->getUsername() ?? throw new \LogicException('A managed account must have a username.'),
            $password,
        );

        $input = new CredentialsEmailInput();
        $input->recipientEmail = trim($request->request->getString('recipientEmail'));
        $violations = $this->validator->validate($input);

        if ($violations->count() > 0) {
            return $this->renderCredentials(
                $credentials,
                $mode,
                $account->getLearningGroup(),
                emailError: $this->translator->trans((string) $violations->get(0)->getMessage()),
            );
        }

        $recipient = $input->recipientEmail;
        $limit = $this->credentialsEmailLimiter
            ->create($user->getId()->toRfc4122())
            ->consume();

        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()), 'Too many credential e-mail requests. Please try again later.');
        }

        $email = (new TemplatedEmail())
            ->from(new Address($this->mailerFrom, 'LearningSide'))
            ->to(new Address($recipient))
            ->subject($this->translator->trans('email.credentials.subject'))
            ->htmlTemplate('email/managed_account_credentials.html.twig')
            ->textTemplate('email/managed_account_credentials.txt.twig')
            ->context([
                'displayName' => $credentials->displayName,
                'username' => $credentials->username,
                'password' => $credentials->password,
                'mode' => $mode,
                'loginUrl' => $this->urlGenerator->generate('app_login', [], UrlGeneratorInterface::ABSOLUTE_URL),
            ]);

        $this->mailer->send($email);

        return $this->renderCredentials($credentials, $mode, $account->getLearningGroup(), emailSent: $recipient);
    }

    #[Route('/groups/accounts/{id}/edit', name: 'app_group_account_edit', methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request, #[CurrentUser] User $user): Response
    {
        $account = $this->findManagedAccount($id);
        $this->denyAccessUnlessGranted(ManagedAccountVoter::MANAGE, $account);

        $input = ManagedAccountEditInput::fromAccount($account);
        $currentGroup = $account->getLearningGroup();
        $groups = $this->groupChoices($user, $currentGroup);
        $form = $this->createForm(ManagedAccountEditType::class, $input, ['groups' => $groups]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $account->setDisplayName($input->displayName);
            $account->setLearningGroup($input->learningGroup);
            $this->entityManager->flush();

            $this->addFlash('success', 'groups.flash.account_updated');

            return $this->redirectAfterAccount($account);
        }

        return $this->render('groups/account_edit.html.twig', [
            'form' => $form,
            'account' => $account,
        ]);
    }

    #[Route('/groups/accounts/{id}/reset-password', name: 'app_group_account_reset_password', methods: ['POST'])]
    public function resetPassword(string $id, Request $request): Response
    {
        $account = $this->findManagedAccount($id);
        $this->denyAccessUnlessGranted(ManagedAccountVoter::MANAGE, $account);

        if (!$this->isCsrfTokenValid('managed_account_reset_'.$account->getId()->toRfc4122(), $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        $credentials = $this->accounts->resetPassword($account);

        return $this->renderCredentials($credentials, 'reset', $account->getLearningGroup());
    }

    #[Route('/groups/accounts/{id}/toggle-active', name: 'app_group_account_toggle_active', methods: ['POST'])]
    public function toggleActive(string $id, Request $request): Response
    {
        $account = $this->findManagedAccount($id);
        $this->denyAccessUnlessGranted(ManagedAccountVoter::MANAGE, $account);

        if (!$this->isCsrfTokenValid('managed_account_toggle_'.$account->getId()->toRfc4122(), $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        if ($account->isActive()) {
            $account->deactivate();
            $this->addFlash('success', 'groups.flash.account_deactivated');
        } else {
            $account->activate();
            $this->addFlash('success', 'groups.flash.account_activated');
        }

        $this->entityManager->flush();

        return $this->redirectAfterAccount($account);
    }

    private function findManagedAccount(string $id): User
    {
        $account = $this->users->findOneById($id);

        if (!$account instanceof User || !$account->isManaged()) {
            throw $this->createNotFoundException('Managed account not found.');
        }

        return $account;
    }

    private function redirectAfterAccount(User $account): RedirectResponse
    {
        $group = $account->getLearningGroup();

        if ($group instanceof LearningGroup && $this->isGranted(LearningGroupVoter::VIEW, $group)) {
            return $this->redirectToRoute('app_group_show', ['id' => $group->getId()->toRfc4122()]);
        }

        return $this->redirectToRoute('app_group_index');
    }

    /**
     * @return list<LearningGroup>
     */
    private function groupChoices(User $user, ?LearningGroup $currentGroup): array
    {
        $groups = $this->groups->findForManager($user);

        if ($currentGroup instanceof LearningGroup) {
            $found = false;

            foreach ($groups as $group) {
                if ($group->getId()->equals($currentGroup->getId())) {
                    $found = true;
                    break;
                }
            }

            if (!$found) {
                $groups[] = $currentGroup;
            }
        }

        return array_values(array_filter(
            $groups,
            static fn (LearningGroup $group): bool => !$group->isArchived()
                || ($currentGroup instanceof LearningGroup && $group->getId()->equals($currentGroup->getId())),
        ));
    }

    /**
     * @param 'created'|'reset' $mode
     */
    private function renderCredentials(
        ManagedCredentials $credentials,
        string $mode,
        ?LearningGroup $group,
        ?string $emailSent = null,
        ?string $emailError = null,
    ): Response {
        $response = $this->render('groups/credentials.html.twig', [
            'credentials' => $credentials,
            'mode' => $mode,
            'group' => $group,
            'emailSent' => $emailSent,
            'emailError' => $emailError,
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
