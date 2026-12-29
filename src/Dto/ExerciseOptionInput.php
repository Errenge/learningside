<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class ExerciseOptionInput
{
    #[Assert\NotBlank(message: 'admin.exercise.option_text_blank')]
    public string $text = '';

    public bool $isCorrect = false;
}
