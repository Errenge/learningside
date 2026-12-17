<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class LessonEditInput
{
    #[Assert\NotBlank(message: 'admin.lesson.title_blank')]
    #[Assert\Length(max: 200, maxMessage: 'admin.lesson.title_too_long')]
    public string $title = '';

    #[Assert\NotBlank(message: 'admin.lesson.body_blank')]
    public string $bodyMarkdown = '';

    #[Assert\PositiveOrZero(message: 'admin.lesson.sort_order_invalid')]
    public int $sortOrder = 0;
}
