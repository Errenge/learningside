<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Content workflow status (see docs/04-datenmodell.md).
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

    public function labelKey(): string
    {
        return 'content.status.'.$this->value;
    }

    public function isPubliclyVisible(): bool
    {
        return self::Published === $this;
    }
}
