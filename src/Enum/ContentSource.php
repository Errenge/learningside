<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Herkunft eines Inhalts: KI-Entwurf oder menschlich erstellt.
 */
enum ContentSource: string
{
    case Ai = 'ai';
    case Human = 'human';

    public function label(): string
    {
        return match ($this) {
            self::Ai => 'KI-entworfen',
            self::Human => 'Menschlich erstellt',
        };
    }
}
