<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Type of a learning group: school class or company training group.
 */
enum LearningGroupKind: string
{
    case School = 'school';
    case Company = 'company';

    public function labelKey(): string
    {
        return 'groups.kind.'.$this->value;
    }
}
