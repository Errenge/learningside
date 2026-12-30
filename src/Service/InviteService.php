<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Invite;
use App\Entity\LearningGroup;
use App\Entity\User;
use App\Enum\InviteStatus;
use App\Exception\InviteEmailTakenException;
use App\Repository\InviteRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Creates e-mail invitations (mode B) and accepts them into verified accounts.
 */
final class InviteService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $users,
        private readonly InviteRepository $invites,
        private readonly MailerInterface $mailer,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TranslatorInterface $translator,
        private readonly UserPasswordHasherInterface $passwordHasher,
        #[Autowire('%app.mailer_from%')]
        private readonly string $mailerFrom,
        #[Autowire('%app.invite_link_lifetime%')]
        private readonly int $linkLifetime,
    ) {
    }

    public function createInvite(
        User $manager,
        string $email,
        ?string $displayName,
        ?LearningGroup $learningGroup,
        ?\DateTimeImmutable $now = null,
    ): Invite {
        $normalizedEmail = mb_strtolower(trim($email));

        if (null !== $learningGroup) {
            if (!$learningGroup->getManager()->getId()->equals($manager->getId())) {
                throw new \InvalidArgumentException('Invitations can only be created for the manager\'s own groups.');
            }

            if ($learningGroup->isArchived()) {
                throw new \InvalidArgumentException('Invitations cannot be created for an archived group.');
            }
        }

        if (null !== $this->users->findOneByEmail($normalizedEmail)) {
            throw new InviteEmailTakenException('An account with this e-mail address already exists.');
        }

        if (null !== $this->invites->findPendingByEmail($normalizedEmail)) {
            throw new \DomainException('A pending invitation for this e-mail address already exists.');
        }

        $createdAt = $now ?? new \DateTimeImmutable();
        $rawToken = bin2hex(random_bytes(32));
        $invite = new Invite(
            $normalizedEmail,
            $manager,
            hash('sha256', $rawToken),
            $createdAt->modify(\sprintf('+%d seconds', $this->linkLifetime)),
            $learningGroup,
            $displayName,
            $createdAt,
        );

        $this->entityManager->persist($invite);
        $this->entityManager->flush();

        try {
            $inviteUrl = $this->urlGenerator->generate('app_accept_invite', [
                'token' => $rawToken,
            ], UrlGeneratorInterface::ABSOLUTE_URL);
            $privacyUrl = $this->urlGenerator->generate('app_legal_privacy', [], UrlGeneratorInterface::ABSOLUTE_URL);

            $emailMessage = (new TemplatedEmail())
                ->from(new Address($this->mailerFrom, 'LearningSide'))
                ->to(new Address($normalizedEmail))
                ->subject($this->translator->trans('email.invite.subject'))
                ->htmlTemplate('email/managed_invite.html.twig')
                ->textTemplate('email/managed_invite.txt.twig')
                ->context([
                    'displayName' => $invite->getDisplayName() ?? $normalizedEmail,
                    'inviteUrl' => $inviteUrl,
                    'privacyUrl' => $privacyUrl,
                    'validityDays' => max(1, intdiv($this->linkLifetime, 86400)),
                ]);

            $this->mailer->send($emailMessage);
        } catch (\Throwable $exception) {
            // Do not leave an unusable pending invitation behind if sending fails.
            $this->entityManager->remove($invite);
            $this->entityManager->flush();

            throw $exception;
        }

        return $invite;
    }

    public function acceptInvite(Invite $invite, string $displayName, string $plainPassword): User
    {
        if (InviteStatus::Pending !== $invite->getStatus() || $invite->isExpired()) {
            throw new \DomainException('The invitation is no longer valid.');
        }

        if (null !== $this->users->findOneByEmail($invite->getEmail())) {
            throw new InviteEmailTakenException('An account with this e-mail address already exists.');
        }

        $user = new User($invite->getEmail(), trim($displayName));
        $user->setPasswordHash($this->passwordHasher->hashPassword($user, $plainPassword));
        $user->markEmailVerified();

        $learningGroup = $invite->getLearningGroup();

        if ($learningGroup instanceof LearningGroup && $learningGroup->isArchived()) {
            $learningGroup = null;
        }

        $user->setLearningGroup($learningGroup);

        $invite->accept();
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
