<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\LearningGroupInput;
use App\Entity\LearningGroup;
use App\Entity\User;
use App\Form\LearningGroupType;
use App\Repository\InviteRepository;
use App\Repository\LearningGroupRepository;
use App\Repository\UserRepository;
use App\Security\Voter\LearningGroupVoter;
use App\Service\GroupProgressService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_GROUP_MANAGER)]
final class GroupController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LearningGroupRepository $groups,
        private readonly UserRepository $users,
        private readonly InviteRepository $invites,
        private readonly GroupProgressService $groupProgress,
    ) {
    }

    #[Route('/groups', name: 'app_group_index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        $groups = $this->groups->findForManager($user);
        $memberCounts = [];

        foreach ($groups as $group) {
            $memberCounts[$group->getId()->toRfc4122()] = $this->users->count(['learningGroup' => $group]);
        }

        return $this->render('groups/index.html.twig', [
            'groups' => $groups,
            'memberCounts' => $memberCounts,
            'accountsWithoutGroup' => $this->users->findManagedWithoutGroup($user),
            'pendingInvites' => $this->invites->findPendingForManager($user),
        ]);
    }

    #[Route('/groups/new', name: 'app_group_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentUser] User $user): Response
    {
        $input = new LearningGroupInput();
        $form = $this->createForm(LearningGroupType::class, $input);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $group = new LearningGroup($input->name, $input->kind, $user, $input->schoolYear);
            $this->entityManager->persist($group);
            $this->entityManager->flush();

            $this->addFlash('success', 'groups.flash.group_created');

            return $this->redirectToRoute('app_group_show', ['id' => $group->getId()->toRfc4122()]);
        }

        return $this->render('groups/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/groups/{id}', name: 'app_group_show', methods: ['GET'])]
    public function show(string $id, #[CurrentUser] User $user): Response
    {
        $group = $this->findGroup($id);
        $this->denyAccessUnlessGranted(LearningGroupVoter::VIEW, $group);

        $members = $this->users->findMembersByGroup($group);

        return $this->render('groups/show.html.twig', [
            'group' => $group,
            'members' => $members,
            'memberProgress' => $this->groupProgress->forMembers($members),
            'canCreateAccounts' => $group->getManager()->getId()->equals($user->getId()),
            'pendingInvites' => $this->invites->findPendingByGroup($group),
        ]);
    }

    #[Route('/groups/{id}/edit', name: 'app_group_edit', methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request): Response
    {
        $group = $this->findGroup($id);
        $this->denyAccessUnlessGranted(LearningGroupVoter::MANAGE, $group);

        $input = LearningGroupInput::fromGroup($group);
        $form = $this->createForm(LearningGroupType::class, $input);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $group->setName($input->name);
            $group->setKind($input->kind);
            $group->setSchoolYear($input->schoolYear);
            $this->entityManager->flush();

            $this->addFlash('success', 'groups.flash.group_updated');

            return $this->redirectToRoute('app_group_show', ['id' => $group->getId()->toRfc4122()]);
        }

        return $this->render('groups/edit.html.twig', [
            'form' => $form,
            'group' => $group,
        ]);
    }

    #[Route('/groups/{id}/archive', name: 'app_group_toggle_archive', methods: ['POST'])]
    public function toggleArchive(string $id, Request $request): Response
    {
        $group = $this->findGroup($id);
        $this->denyAccessUnlessGranted(LearningGroupVoter::MANAGE, $group);

        if (!$this->isCsrfTokenValid('group_archive_'.$group->getId()->toRfc4122(), $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        if ($group->isArchived()) {
            $group->unarchive();
            $this->addFlash('success', 'groups.flash.group_unarchived');
        } else {
            $group->archive();
            $this->addFlash('success', 'groups.flash.group_archived');
        }

        $this->entityManager->flush();

        return $this->redirectToRoute('app_group_show', ['id' => $group->getId()->toRfc4122()]);
    }

    private function findGroup(string $id): LearningGroup
    {
        $group = $this->groups->findOneById($id);

        if (!$group instanceof LearningGroup) {
            throw $this->createNotFoundException('Group not found.');
        }

        return $group;
    }
}
