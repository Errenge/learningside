<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Content-Workflow-Status (siehe docs/04-datenmodell.md).
 */
enum ContentStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Published = 'published';
    case Rejected = 'rejected';
    case Flagged = 'flagged';
    case InReview = 'in_review';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Entwurf',
            self::Submitted => 'Eingereicht',
            self::Published => 'Veröffentlicht',
            self::Rejected => 'Abgelehnt',
            self::Flagged => 'Gemeldet',
            self::InReview => 'In Prüfung',
            self::Archived => 'Archiviert',
        };
    }

    public function isPubliclyVisible(): bool
    {
        return self::Published === $this;
    }
}
