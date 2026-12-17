<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Topic;
use Symfony\Component\Validator\Constraints as Assert;

final class LessonCreateInput
{
    #[Assert\NotNull(message: 'admin.lesson.topic_required')]
    public ?Topic $topic = null;

    #[Assert\NotBlank(message: 'admin.lesson.slug_blank')]
    #[Assert\Length(max: 120, maxMessage: 'admin.lesson.slug_invalid')]
    #[Assert\Regex(pattern: '/^[a-z0-9][a-z0-9-]*$/', message: 'admin.lesson.slug_invalid')]
    public string $slug = '';

    #[Assert\NotBlank(message: 'admin.lesson.title_blank')]
    #[Assert\Length(max: 200, maxMessage: 'admin.lesson.title_too_long')]
    public string $title = '';

    #[Assert\NotBlank(message: 'admin.lesson.body_blank')]
    public string $bodyMarkdown = '';

    #[Assert\PositiveOrZero(message: 'admin.lesson.sort_order_invalid')]
    public int $sortOrder = 0;
}
