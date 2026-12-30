<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

final class UploadInput
{
    #[Assert\NotNull(message: 'uploads.validation.file_required')]
    public ?UploadedFile $file = null;

    #[Assert\Length(max: 500, maxMessage: 'uploads.validation.note_too_long')]
    public ?string $note = null;

    #[Assert\IsTrue(message: 'uploads.validation.rights_required')]
    public bool $rightsConfirmed = false;
}
