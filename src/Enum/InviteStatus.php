<?php

declare(strict_types=1);

namespace App\Enum;

enum InviteStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Expired = 'expired';
    case Revoked = 'revoked';

    public function labelKey(): string
    {
        return 'groups.invite.status_'.$this->value;
    }
}
