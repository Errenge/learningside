<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Difficulty level of an exercise.
 */
enum Difficulty: string
{
    case Easy = 'easy';
    case Medium = 'medium';
    case Hard = 'hard';

    public function labelKey(): string
    {
        return 'exercise.difficulty.'.$this->value;
    }
}
