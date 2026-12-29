<?php

declare(strict_types=1);

namespace App\Dto;

use App\Validator\StrongPassword;
use Symfony\Component\Validator\Constraints as Assert;

final class ChangePasswordInput
{
    public string $currentPassword = '';

    #[Assert\NotBlank(message: 'common.password.blank')]
    #[StrongPassword]
    public string $plainPassword = '';
}
