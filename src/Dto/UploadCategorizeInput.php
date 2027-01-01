<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\User;

final class UploadCategorizeInput
{
    public ?Profession $profession = null;

    public ?Topic $topic = null;

    public ?User $assignedTo = null;
}
