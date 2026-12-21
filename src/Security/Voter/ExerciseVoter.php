<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Exercise;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Exercise visibility: published = everyone, anything else only for the author,
 * a moderator or an admin.
 *
 * @extends Voter<string, Exercise>
 */
final class ExerciseVoter extends Voter
{
    public const string VIEW = 'VIEW';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VIEW === $attribute && $subject instanceof Exercise;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        if ($subject->getStatus()->isPubliclyVisible()) {
            return true;
        }

        $user = $token->getUser();

        if (!$user instanceof User) {
            return false;
        }

        $createdBy = $subject->getCreatedBy();

        if ($user === $createdBy) {
            return true;
        }

        if (null !== $createdBy && $user->getId()->equals($createdBy->getId())) {
            return true;
        }

        $roles = $user->getRoles();

        return \in_array(User::ROLE_ADMIN, $roles, true)
            || \in_array(User::ROLE_MODERATOR, $roles, true);
    }
}
