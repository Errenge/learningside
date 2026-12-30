<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Upload;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Uploads are private: only the uploader and authorised staff (moderators,
 * group managers, admins) may access them.
 *
 * @extends Voter<string, Upload>
 */
final class UploadVoter extends Voter
{
    public const string VIEW = 'VIEW';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VIEW === $attribute && $subject instanceof Upload;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            return false;
        }

        if ($subject->getUploadedBy()->getId()->equals($user->getId())) {
            return true;
        }

        $roles = $user->getRoles();

        return \in_array(User::ROLE_ADMIN, $roles, true)
            || \in_array(User::ROLE_MODERATOR, $roles, true)
            || \in_array(User::ROLE_GROUP_MANAGER, $roles, true);
    }
}
