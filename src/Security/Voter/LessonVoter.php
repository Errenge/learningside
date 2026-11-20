<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Lesson;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Sichtbarkeit von Lektionen: veröffentlicht = für alle, alles andere nur
 * für Autor, Moderator oder Admin.
 *
 * @extends Voter<string, Lesson>
 */
final class LessonVoter extends Voter
{
    public const string VIEW = 'VIEW';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VIEW === $attribute && $subject instanceof Lesson;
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

        if ($user === $subject->getCreatedBy()) {
            return true;
        }

        $roles = $user->getRoles();

        return \in_array(User::ROLE_ADMIN, $roles, true)
            || \in_array(User::ROLE_MODERATOR, $roles, true);
    }
}
