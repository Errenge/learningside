<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AttemptRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: AttemptRepository::class)]
#[ORM\Table(name: 'attempt')]
class Attempt
{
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

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
