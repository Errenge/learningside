<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Exercise;

final readonly class ExerciseProgress
{
    public function __construct(
        public Exercise $exercise,
        public int $attempts,
        public int $bestScore,
        public bool $passed,
    ) {
    }
}
