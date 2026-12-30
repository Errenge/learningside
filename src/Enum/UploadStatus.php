<?php

declare(strict_types=1);

namespace App\Enum;

enum UploadStatus: string
{
    case New = 'new';
    case InReview = 'in_review';
    case Converted = 'converted';
    case Rejected = 'rejected';
    case Archived = 'archived';

    public function labelKey(): string
    {
        return 'uploads.status.'.$this->value;
    }
}
