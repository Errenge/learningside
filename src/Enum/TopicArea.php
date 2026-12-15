<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Content pillar: vocational school (learning fields) or training company.
 */
enum TopicArea: string
{
    case School = 'school';
    case Company = 'company';

    public function labelKey(): string
    {
        return 'content.area.'.$this->value;
    }
}
