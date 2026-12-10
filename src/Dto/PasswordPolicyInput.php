<?php

declare(strict_types=1);

namespace App\Dto;

use App\Validator\StrongPassword;
use Symfony\Component\Validator\Constraints as Assert;

final class PasswordPolicyInput
{
    #[Assert\NotBlank(message: 'Bitte gib ein Passwort ein.')]
    #[StrongPassword]
    public string $plainPassword = '';
}
