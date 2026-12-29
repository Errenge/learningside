<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ManagedCredentials;
use App\Entity\LearningGroup;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Creates managed (pseudonymous) accounts and resets their one-time passwords.
 */
final class ManagedAccountService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $users,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly UsernameGenerator $usernames,
        private readonly OneTimePasswordGenerator $passwords,
    ) {
    }

    public function create(User $manager, string $displayName, ?LearningGroup $learningGroup = null): ManagedCredentials
    {
        if (null !== $learningGroup) {
            if (!$learningGroup->getManager()->getId()->equals($manager->getId())) {
                throw new \InvalidArgumentException('Accounts can only be created in the manager\'s own groups.');
            }

            if ($learningGroup->isArchived()) {
                throw new \InvalidArgumentException('Accounts cannot be created in an archived group.');
            }
        }

        $username = $this->usernames->generate(
            $displayName,
            fn (string $candidate): bool => null !== $this->users->findOneByUsername($candidate),
        );
        $password = $this->passwords->generate();

        $account = User::createManaged($username, trim($displayName), $manager, $learningGroup);
        $account->setPasswordHash($this->passwordHasher->hashPassword($account, $password));
        $account->markInitialPasswordShown();

        $this->entityManager->persist($account);
        $this->entityManager->flush();

        return new ManagedCredentials(
            $account->getId()->toRfc4122(),
            $account->getDisplayName(),
            $username,
            $password,
        );
    }

    public function resetPassword(User $account): ManagedCredentials
    {
        if (!$account->isManaged()) {
            throw new \InvalidArgumentException('Only managed accounts can receive a one-time password.');
        }

        $password = $this->passwords->generate();
        $account->setPasswordHash($this->passwordHasher->hashPassword($account, $password));
        $account->requirePasswordChange();
        $account->markInitialPasswordShown();

        $this->entityManager->flush();

        return new ManagedCredentials(
            $account->getId()->toRfc4122(),
            $account->getDisplayName(),
            $account->getUsername() ?? throw new \LogicException('A managed account must have a username.'),
            $password,
        );
    }
}
