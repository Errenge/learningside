<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\LearningGroup;
use Symfony\Component\Validator\Constraints as Assert;

final class InviteCreateInput
{
    #[Assert\NotBlank(message: 'groups.invite.email_blank')]
    #[Assert\Email(message: 'groups.invite.email_invalid')]
    #[Assert\Length(max: 180, maxMessage: 'groups.invite.email_too_long')]
    public string $email = '';

    #[Assert\Length(max: 100, maxMessage: 'registration.display_name.too_long')]
    public ?string $displayName = null;

    public ?LearningGroup $learningGroup = null;
}
