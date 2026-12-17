<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\ContentSource;
use Symfony\Component\Validator\Constraints as Assert;

final class FactEditInput
{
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

    public ContentSource $origin = ContentSource::Ai;

    public bool $active = true;
}
