<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class CredentialsEmailInput
{
    #[Assert\NotBlank(message: 'groups.credentials.email_invalid')]
    #[Assert\Email(message: 'groups.credentials.email_invalid')]
    #[Assert\Length(max: 180, maxMessage: 'groups.credentials.email_invalid')]
    public string $recipientEmail = '';
}
