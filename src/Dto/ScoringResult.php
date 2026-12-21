<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class ScoringResult
{
    public function __construct(
        public int $score,
        public bool $passed,
    ) {
    }
}
