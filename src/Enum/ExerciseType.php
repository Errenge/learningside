<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Exercise type (see docs/04-datenmodell.md). Phase 1 only supports MC types.
 */
enum ExerciseType: string
{
    case McSingle = 'mc_single';
    case McMultiple = 'mc_multiple';

    public function labelKey(): string
    {
        return 'exercise.type.'.$this->value;
    }
}
