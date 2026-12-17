<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class ProfessionInput
{
    #[Assert\NotBlank(message: 'admin.profession.slug_blank')]
    #[Assert\Length(max: 100, maxMessage: 'admin.profession.slug_invalid')]
    #[Assert\Regex(pattern: '/^[a-z0-9][a-z0-9-]*$/', message: 'admin.profession.slug_invalid')]
    public string $slug = '';

    #[Assert\NotBlank(message: 'admin.profession.name_blank')]
    #[Assert\Length(max: 150, maxMessage: 'admin.profession.name_too_long')]
    public string $name = '';

    #[Assert\Length(max: 2000, maxMessage: 'admin.profession.description_too_long')]
    public ?string $description = null;

    public bool $active = true;
}
