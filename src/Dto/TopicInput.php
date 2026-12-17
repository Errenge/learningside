<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Profession;
use App\Enum\TopicArea;
use Symfony\Component\Validator\Constraints as Assert;

final class TopicInput
{
    #[Assert\NotNull(message: 'admin.topic.profession_required')]
    public ?Profession $profession = null;

    public TopicArea $area = TopicArea::School;

    #[Assert\NotBlank(message: 'admin.topic.slug_blank')]
    #[Assert\Length(max: 100, maxMessage: 'admin.topic.slug_invalid')]
    #[Assert\Regex(pattern: '/^[a-z0-9][a-z0-9-]*$/', message: 'admin.topic.slug_invalid')]
    public string $slug = '';

    #[Assert\NotBlank(message: 'admin.topic.title_blank')]
    #[Assert\Length(max: 200, maxMessage: 'admin.topic.title_too_long')]
    public string $title = '';

    #[Assert\Length(max: 2000, maxMessage: 'admin.topic.description_too_long')]
    public ?string $description = null;

    #[Assert\Range(min: 1, max: 99, notInRangeMessage: 'admin.topic.lf_number_invalid')]
    public ?int $lfNumber = null;

    #[Assert\PositiveOrZero(message: 'admin.topic.sort_order_invalid')]
    public int $sortOrder = 0;
}
