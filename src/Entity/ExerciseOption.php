<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'exercise_option')]
class ExerciseOption
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Exercise::class, inversedBy: 'options')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Exercise $exercise;

    #[ORM\Column(type: Types::TEXT)]
    private string $text;

    #[ORM\Column]
    private bool $isCorrect;

    #[ORM\Column]
    private int $sortOrder = 0;

    public function __construct(Exercise $exercise, string $text, bool $isCorrect, int $sortOrder = 0)
    {
        $this->id = Uuid::v7();
        $this->exercise = $exercise;
        $this->text = $text;
        $this->isCorrect = $isCorrect;
        $this->sortOrder = $sortOrder;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getExercise(): Exercise
    {
        return $this->exercise;
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function setText(string $text): void
    {
        if ($this->text === $text) {
            return;
        }

        $this->text = $text;
        $this->exercise->markUpdated();
    }

    public function isCorrect(): bool
    {
        return $this->isCorrect;
    }

    public function setCorrect(bool $isCorrect): void
    {
        if ($this->isCorrect === $isCorrect) {
            return;
        }

        $this->isCorrect = $isCorrect;
        $this->exercise->markUpdated();
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function setSortOrder(int $sortOrder): void
    {
        if ($this->sortOrder === $sortOrder) {
            return;
        }

        $this->sortOrder = $sortOrder;
        $this->exercise->markUpdated();
    }
}
