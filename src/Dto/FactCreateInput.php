<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Profession;
use App\Enum\ContentSource;
use Symfony\Component\Validator\Constraints as Assert;

final class FactCreateInput
{
    #[Assert\NotBlank(message: 'admin.fact.key_blank')]
    #[Assert\Length(max: 80, maxMessage: 'admin.fact.key_invalid')]
    #[Assert\Regex(pattern: '/^[a-z0-9][a-z0-9-]{2,79}$/', message: 'admin.fact.key_invalid')]
    public string $key = '';

    public ?Profession $profession = null;

    #[Assert\NotBlank(message: 'admin.fact.text_blank')]
    #[Assert\Length(max: 300, maxMessage: 'admin.fact.text_too_long')]
    public string $text = '';

    #[Assert\NotBlank(message: 'admin.fact.source_blank')]
    #[Assert\Length(max: 255, maxMessage: 'admin.fact.source_too_long')]
    public string $source = '';

    #[Assert\Url(message: 'admin.fact.source_url_invalid', requireTld: false)]
    #[Assert\Regex(pattern: '#^https?://#i', message: 'admin.fact.source_url_invalid')]
    #[Assert\Length(max: 255, maxMessage: 'admin.fact.source_url_invalid')]
    public ?string $sourceUrl = null;

    public ContentSource $origin = ContentSource::Human;

    public bool $active = true;
}
