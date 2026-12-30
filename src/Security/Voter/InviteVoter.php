<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Invite;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Invitations can only be managed by the inviting manager or an admin.
 *
 * @extends Voter<string, Invite>
 */
final class InviteVoter extends Voter
{
    public const string MANAGE = 'MANAGE_INVITE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::MANAGE === $attribute && $subject instanceof Invite;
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

        return $subject->getInvitedBy()->getId()->equals($user->getId());
    }
}
