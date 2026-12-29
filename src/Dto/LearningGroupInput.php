<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\LearningGroup;
use App\Enum\LearningGroupKind;
use Symfony\Component\Validator\Constraints as Assert;

final class LearningGroupInput
{
    #[Assert\NotBlank(message: 'groups.validation.name_blank')]
    #[Assert\Length(
        min: 2,
        max: 120,
        minMessage: 'groups.validation.name_too_short',
        maxMessage: 'groups.validation.name_too_long',
    )]
    public string $name = '';

    public LearningGroupKind $kind = LearningGroupKind::School;

    #[Assert\Length(max: 40, maxMessage: 'groups.validation.school_year_too_long')]
    public ?string $schoolYear = null;

    public static function fromGroup(LearningGroup $group): self
    {
        $input = new self();
        $input->name = $group->getName();
        $input->kind = $group->getKind();
        $input->schoolYear = $group->getSchoolYear();

        return $input;
    }
}
