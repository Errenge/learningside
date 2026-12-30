<?php

declare(strict_types=1);

namespace App\Dto;

use App\Validator\StrongPassword;
use Symfony\Component\Validator\Constraints as Assert;

final class InviteAcceptInput
{
    #[Assert\NotBlank(message: 'registration.display_name.blank')]
    #[Assert\Length(
        min: 2,
        max: 100,
        minMessage: 'registration.display_name.too_short',
        maxMessage: 'registration.display_name.too_long',
    )]
    public string $displayName = '';

    #[Assert\NotBlank(message: 'registration.password.blank')]
    #[StrongPassword]
    public string $plainPassword = '';

    #[Assert\IsTrue(message: 'registration.accept_legal.required')]
    public bool $acceptLegal = false;
}
