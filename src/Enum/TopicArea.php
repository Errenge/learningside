<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Inhaltliche Säule: Berufsschule (Lernfelder) oder Ausbildungsbetrieb.
 */
enum TopicArea: string
{
    case School = 'school';
    case Company = 'company';

    public function label(): string
    {
        return match ($this) {
            self::School => 'Schule',
            self::Company => 'Betrieb',
        };
    }
}
