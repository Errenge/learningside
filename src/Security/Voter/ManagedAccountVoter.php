<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Managed accounts can only be managed by the manager who created them or an admin.
 *
 * @extends Voter<string, User>
 */
final class ManagedAccountVoter extends Voter
{
    public const string MANAGE = 'MANAGE_MANAGED_ACCOUNT';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::MANAGE === $attribute && $subject instanceof User && $subject->isManaged();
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

        $managedBy = $subject->getManagedBy();

        return null !== $managedBy && $managedBy->getId()->equals($user->getId());
    }
}
