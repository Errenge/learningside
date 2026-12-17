<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class RejectInput
{
    #[Assert\NotBlank(message: 'admin.reject.reason_blank')]
    #[Assert\Length(max: 500, maxMessage: 'admin.reject.reason_too_long')]
    public string $reason = '';
}
