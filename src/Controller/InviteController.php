<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\InviteCreateInput;
use App\Entity\Invite;
use App\Entity\LearningGroup;
use App\Entity\User;
use App\Enum\InviteStatus;
use App\Exception\InviteEmailTakenException;
use App\Form\InviteCreateType;
use App\Repository\InviteRepository;
use App\Repository\LearningGroupRepository;
use App\Repository\UserRepository;
use App\Security\Voter\InviteVoter;
use App\Security\Voter\LearningGroupVoter;
use App\Service\InviteService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted(User::ROLE_GROUP_MANAGER)]
final class InviteController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly InviteRepository $invites,
        private readonly LearningGroupRepository $groups,
        private readonly UserRepository $users,
        private readonly InviteService $inviteService,
        private readonly TranslatorInterface $translator,
        private readonly RateLimiterFactory $invitesLimiter,
        #[Autowire('%app.invite_link_lifetime%')]
        private readonly int $inviteLifetime,
    ) {
    }

    #[Route('/groups/invites/new', name: 'app_group_invite_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentUser] User $user): Response
    {
        $input = new InviteCreateInput();
        $ownedGroups = $this->groups->findOwnedBy($user, true);
        $prefillGroup = $request->query->getString('group');

        if ('' !== $prefillGroup) {
            foreach ($ownedGroups as $group) {
                if ($group->getId()->toRfc4122() === $prefillGroup) {
                    $input->learningGroup = $group;
                    break;
                }
            }

            if (!$input->learningGroup instanceof LearningGroup) {
                throw $this->createNotFoundException('Group not found.');
            }
        }

        $form = $this->createForm(InviteCreateType::class, $input, ['groups' => $ownedGroups]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $limit = $this->invitesLimiter
                ->create($user->getId()->toRfc4122())
                ->consume();

            if (!$limit->isAccepted()) {
                throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()), 'Too many invitation requests. Please try again later.');
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            if (null !== $this->users->findOneByEmail($input->email) || null !== $this->invites->findPendingByEmail($input->email)) {
                $form->get('email')->addError(new FormError($this->translator->trans('groups.invite.unavailable')));
            } else {
                try {
                    $invite = $this->inviteService->createInvite($user, $input->email, $input->displayName, $input->learningGroup);
                    $this->addFlash('success', 'groups.flash.invite_sent');

                    $group = $invite->getLearningGroup();

                    if ($group instanceof LearningGroup && $this->isGranted(LearningGroupVoter::VIEW, $group)) {
                        return $this->redirectToRoute('app_group_show', ['id' => $group->getId()->toRfc4122()]);
                    }

                    return $this->redirectToRoute('app_group_index');
                } catch (InviteEmailTakenException|\DomainException) {
                    $form->get('email')->addError(new FormError($this->translator->trans('groups.invite.unavailable')));
                } catch (TransportExceptionInterface) {
                    $form->addError(new FormError($this->translator->trans('groups.invite.send_failed')));
                }
            }
        }

        return $this->render('groups/invite_new.html.twig', [
            'form' => $form,
            'inviteDays' => max(1, intdiv($this->inviteLifetime, 86400)),
        ]);
    }

    #[Route('/groups/invites/{id}/revoke', name: 'app_group_invite_revoke', methods: ['POST'])]
    public function revoke(string $id, Request $request): Response
    {
        $invite = $this->invites->findOneById($id);

        if (!$invite instanceof Invite) {
            throw $this->createNotFoundException('Invitation not found.');
        }

        $this->denyAccessUnlessGranted(InviteVoter::MANAGE, $invite);

        if (!$this->isCsrfTokenValid('group_invite_revoke_'.$invite->getId()->toRfc4122(), $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        $group = $invite->getLearningGroup();

        if (InviteStatus::Pending === $invite->getStatus()) {
            $invite->revoke();
            $this->entityManager->flush();
            $this->addFlash('success', 'groups.flash.invite_revoked');
        } else {
            $this->addFlash('error', 'groups.flash.invite_not_pending');
        }

        if ($group instanceof LearningGroup && $this->isGranted(LearningGroupVoter::VIEW, $group)) {
            return $this->redirectToRoute('app_group_show', ['id' => $group->getId()->toRfc4122()]);
        }

        return $this->redirectToRoute('app_group_index');
    }
}
