<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\LearningGroup;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Learning groups can only be viewed and managed by their manager or an admin.
 *
 * @extends Voter<string, LearningGroup>
 */
final class LearningGroupVoter extends Voter
{
    public const string VIEW = 'VIEW';
    public const string MANAGE = 'MANAGE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::MANAGE], true) && $subject instanceof LearningGroup;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            return false;
        }

        if (\in_array(User::ROLE_ADMIN, $user->getRoles(), true)) {
            return true;
        }

        return $subject->getManager()->getId()->equals($user->getId());
    }
}
