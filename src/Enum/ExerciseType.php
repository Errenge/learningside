<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Exercise type (see docs/04-datenmodell.md).
 */
enum ExerciseType: string
{
    case McSingle = 'mc_single';
    case McMultiple = 'mc_multiple';
    case Freetext = 'freetext';
    case Flashcard = 'flashcard';

    public function labelKey(): string
    {
        return 'exercise.type.'.$this->value;
    }
}
