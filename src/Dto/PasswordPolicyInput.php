<?php

declare(strict_types=1);

namespace App\Dto;

use App\Validator\StrongPassword;
use Symfony\Component\Validator\Constraints as Assert;

class PasswordPolicyInput
{
    #[Assert\NotBlank(message: 'common.password.blank')]
    #[StrongPassword]
    public string $plainPassword = '';
}
