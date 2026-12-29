<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\LearningGroup;
use App\Entity\User;
use Symfony\Component\Validator\Constraints as Assert;

final class ManagedAccountEditInput
{
    #[Assert\NotBlank(message: 'registration.display_name.blank')]
    #[Assert\Length(
        min: 2,
        max: 100,
        minMessage: 'registration.display_name.too_short',
        maxMessage: 'registration.display_name.too_long',
    )]
    public string $displayName = '';

    public ?LearningGroup $learningGroup = null;

    public static function fromAccount(User $account): self
    {
        $input = new self();
        $input->displayName = $account->getDisplayName();
        $input->learningGroup = $account->getLearningGroup();

        return $input;
    }
}
