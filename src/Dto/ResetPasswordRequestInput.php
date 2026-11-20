<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class ResetPasswordRequestInput
{
    #[Assert\NotBlank(message: 'Bitte gib deine E-Mail-Adresse ein.')]
    #[Assert\Email(message: 'Bitte gib eine gültige E-Mail-Adresse ein.')]
    public string $email = '';
}
