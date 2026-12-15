<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Origin of a piece of content: AI draft or human-authored.
 */
enum ContentSource: string
{
    case Ai = 'ai';
    case Human = 'human';

    public function labelKey(): string
    {
        return 'content.source.'.$this->value;
    }
}
