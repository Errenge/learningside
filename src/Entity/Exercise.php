<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Repository\ExerciseRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: ExerciseRepository::class)]
#[ORM\Table(name: 'exercise')]
class Exercise
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Topic::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Topic $topic;

    #[ORM\ManyToOne(targetEntity: Lesson::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Lesson $lesson = null;

    #[ORM\Column(enumType: ExerciseType::class)]
    private ExerciseType $type;

    #[ORM\Column(enumType: Difficulty::class)]
    private Difficulty $difficulty;

    #[ORM\Column(type: Types::TEXT)]
    private string $questionMarkdown;

    #[ORM\Column(type: Types::TEXT)]
    private string $explanationMarkdown;

    #[ORM\Column(enumType: ContentStatus::class)]
    private ContentStatus $status;

    #[ORM\Column(enumType: ContentSource::class)]
    private ContentSource $source;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $reviewedBy = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $reviewedAt = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $reviewNote = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /**
     * @var Collection<int, ExerciseOption>
     */
    #[ORM\OneToMany(
        targetEntity: ExerciseOption::class,
        mappedBy: 'exercise',
        cascade: ['persist', 'remove'],
        orphanRemoval: true,
    )]
    #[ORM\OrderBy(['sortOrder' => 'ASC'])]
    private Collection $options;

    public function __construct(
        Topic $topic,
        ExerciseType $type,
        Difficulty $difficulty,
        string $questionMarkdown,
        string $explanationMarkdown,
        ContentStatus $status,
        ContentSource $source,
        ?Lesson $lesson = null,
        \DateTimeImmutable $createdAt = new \DateTimeImmutable(),
    ) {
        $this->id = Uuid::v7();
        $this->topic = $topic;
        $this->lesson = $lesson;
        $this->type = $type;
        $this->difficulty = $difficulty;
        $this->questionMarkdown = $questionMarkdown;
        $this->explanationMarkdown = $explanationMarkdown;
        $this->status = $status;
        $this->source = $source;
        $this->createdAt = $createdAt;
        $this->updatedAt = $createdAt;
        $this->options = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getTopic(): Topic
    {
        return $this->topic;
    }

    public function getLesson(): ?Lesson
    {
        return $this->lesson;
    }

    public function getType(): ExerciseType
    {
        return $this->type;
    }

    public function getDifficulty(): Difficulty
    {
        return $this->difficulty;
    }

    public function getQuestionMarkdown(): string
    {
        return $this->questionMarkdown;
    }

    public function getExplanationMarkdown(): string
    {
        return $this->explanationMarkdown;
    }

    public function getStatus(): ContentStatus
    {
        return $this->status;
    }

    public function setStatus(ContentStatus $status): void
    {
        $this->status = $status;
        $this->touch();
    }

    public function getSource(): ContentSource
    {
        return $this->source;
    }

    public function setSource(ContentSource $source): void
    {
        $this->source = $source;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?User $createdBy): void
    {
        $this->createdBy = $createdBy;
    }

    public function getReviewedBy(): ?User
    {
        return $this->reviewedBy;
    }

    public function setReviewedBy(?User $reviewedBy): void
    {
        $this->reviewedBy = $reviewedBy;
    }

    public function getReviewedAt(): ?\DateTimeImmutable
    {
        return $this->reviewedAt;
    }

    public function setReviewedAt(?\DateTimeImmutable $reviewedAt): void
    {
        $this->reviewedAt = $reviewedAt;
    }

    public function getReviewNote(): ?string
    {
        return $this->reviewNote;
    }

    public function setReviewNote(?string $reviewNote): void
    {
        $this->reviewNote = $reviewNote;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @return Collection<int, ExerciseOption>
     */
    public function getOptions(): Collection
    {
        return $this->options;
    }

    public function addOption(string $text, bool $isCorrect, int $sortOrder = 0): ExerciseOption
    {
        $option = new ExerciseOption($this, $text, $isCorrect, $sortOrder);
        $this->options->add($option);

        return $option;
    }

    /**
     * Updates the content fields and marks the exercise as changed.
     *
     * @return bool true when question, explanation or difficulty actually changed
     */
    public function updateContent(string $questionMarkdown, string $explanationMarkdown, Difficulty $difficulty): bool
    {
        if (
            $this->questionMarkdown === $questionMarkdown
            && $this->explanationMarkdown === $explanationMarkdown
            && $this->difficulty === $difficulty
        ) {
            return false;
        }

        $this->questionMarkdown = $questionMarkdown;
        $this->explanationMarkdown = $explanationMarkdown;
        $this->difficulty = $difficulty;
        $this->touch();

        return true;
    }

    public function markUpdated(): void
    {
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
