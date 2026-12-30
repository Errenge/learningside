<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\InviteAcceptInput;
use App\Entity\Invite;
use App\Enum\InviteStatus;
use App\Exception\InviteEmailTakenException;
use App\Form\InviteAcceptType;
use App\Repository\InviteRepository;
use App\Service\InviteService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class InviteAcceptController extends AbstractController
{
    public function __construct(
        private readonly InviteRepository $invites,
        private readonly InviteService $inviteService,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/invite/{token}', name: 'app_accept_invite', methods: ['GET', 'POST'])]
    public function accept(string $token, Request $request): Response
    {
        $invite = $this->invites->findOneByTokenHash(hash('sha256', $token));

        if (!$invite instanceof Invite) {
            return $this->invalid('invite.error.invalid', 404);
        }

        if (InviteStatus::Accepted === $invite->getStatus()) {
            return $this->invalid('invite.error.accepted', 410);
        }

        if (InviteStatus::Revoked === $invite->getStatus()) {
            return $this->invalid('invite.error.revoked', 410);
        }

        if (InviteStatus::Expired === $invite->getStatus() || $invite->isExpired()) {
            if (InviteStatus::Pending === $invite->getStatus()) {
                $invite->expire();
                $this->entityManager->flush();
            }

            return $this->invalid('invite.error.expired', 410);
        }

        $input = new InviteAcceptInput();
        $input->displayName = $invite->getDisplayName() ?? '';
        $form = $this->createForm(InviteAcceptType::class, $input);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->inviteService->acceptInvite($invite, $input->displayName, $input->plainPassword);
            } catch (InviteEmailTakenException) {
                return $this->invalid('invite.error.email_taken', 409);
            } catch (\DomainException) {
                return $this->invalid('invite.error.expired', 410);
            }

            $this->addFlash('success', 'invite.flash.accepted');

            return $this->redirectToRoute('app_login');
        }

        return $this->render('invite/accept.html.twig', [
            'form' => $form,
            'invite' => $invite,
        ]);
    }

    private function invalid(string $reason, int $status): Response
    {
        return $this->render('invite/invalid.html.twig', [
            'reason' => $reason,
        ], new Response('', $status));
    }
}
