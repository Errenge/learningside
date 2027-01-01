<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ExerciseType;
use App\Repository\AttemptRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: AttemptRepository::class)]
#[ORM\Table(name: 'attempt')]
class Attempt
{
    public const string KIND_FREETEXT = 'freetext';
    public const string KIND_FLASHCARD = 'flashcard';

    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: Exercise::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Exercise $exercise;

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $answer;

    #[ORM\Column]
    private int $score;

    #[ORM\Column]
    private bool $passed;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /**
     * @param array<string, mixed> $answer
     */
    public function __construct(
        User $user,
        Exercise $exercise,
        array $answer,
        int $score,
        ?\DateTimeImmutable $createdAt = null,
    ) {
        if ($score < 0 || $score > 100) {
            throw new \InvalidArgumentException('Attempt score must be between 0 and 100.');
        }

        $this->id = Uuid::v7();
        $this->user = $user;
        $this->exercise = $exercise;
        $this->answer = $answer;
        $this->score = $score;
        $this->passed = 100 === $score;
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getExercise(): Exercise
    {
        return $this->exercise;
    }

    /**
     * @return array<string, mixed>
     */
    public function getAnswer(): array
    {
        return $this->answer;
    }

    public function getScore(): int
    {
        return $this->score;
    }

    public function isPassed(): bool
    {
        return $this->passed;
    }

    public function getAnswerText(): string
    {
        $text = $this->answer['text'] ?? '';

        return \is_string($text) ? $text : '';
    }

    public function isSelfAssessed(): bool
    {
        return true === ($this->answer['selfAssessed'] ?? false);
    }

    public function isFreetext(): bool
    {
        return self::KIND_FREETEXT === ($this->answer['kind'] ?? null);
    }

    public function isFlashcard(): bool
    {
        return self::KIND_FLASHCARD === ($this->answer['kind'] ?? null);
    }

    /**
     * Old attempts must not be treated as results of a different exercise type
     * after an admin switched the exercise type (MC <-> free text <-> flashcard).
     */
    public function matchesExerciseType(): bool
    {
        return match ($this->exercise->getType()) {
            ExerciseType::Freetext => $this->isFreetext(),
            ExerciseType::Flashcard => $this->isFlashcard(),
            ExerciseType::McSingle, ExerciseType::McMultiple => !$this->isFreetext() && !$this->isFlashcard(),
        };
    }

    /**
     * Applies the learner's self-assessment for a free-text answer (100 = passed, 0 = not passed).
     */
    public function selfAssess(bool $correct): void
    {
        if (ExerciseType::Freetext !== $this->exercise->getType() || !$this->isFreetext()) {
            throw new \LogicException('Only free-text attempts can be self-assessed.');
        }

        if ($this->isSelfAssessed()) {
            throw new \LogicException('This attempt has already been self-assessed.');
        }

        $this->answer['selfAssessed'] = true;
        $this->answer['correct'] = $correct;
        $this->score = $correct ? 100 : 0;
        $this->passed = $correct;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
