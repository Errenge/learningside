<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Repository\ExerciseRevisionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Immutable content snapshot of an exercise used for pending changes and history.
 *
 * The live exercise row keeps the currently published content; changes to a
 * published exercise are staged as a pending revision until reviewed.
 */
#[ORM\Entity(repositoryClass: ExerciseRevisionRepository::class)]
#[ORM\Table(name: 'exercise_revision')]
#[ORM\UniqueConstraint(name: 'uniq_exercise_revision_version', columns: ['exercise_id', 'version_number'])]
class ExerciseRevision
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Exercise::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Exercise $exercise;

    #[ORM\Column]
    private int $versionNumber;

    #[ORM\Column(length: 120)]
    private string $slug;

    #[ORM\Column(enumType: ExerciseType::class)]
    private ExerciseType $type;

    #[ORM\Column(enumType: Difficulty::class)]
    private Difficulty $difficulty;

    #[ORM\Column(type: Types::TEXT)]
    private string $questionMarkdown;

    #[ORM\Column(type: Types::TEXT)]
    private string $explanationMarkdown;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $sampleSolutionMarkdown = null;

    /**
     * @var list<array{text: string, isCorrect: bool, sortOrder: int}>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $options;

    #[ORM\Column(enumType: ContentSource::class)]
    private ContentSource $source;

    #[ORM\Column(enumType: ContentStatus::class)]
    private ContentStatus $status;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $reviewedBy = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $reviewedAt = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $reviewNote = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /**
     * @param list<array{text: string, isCorrect: bool, sortOrder: int}> $options
     */
    public function __construct(
        Exercise $exercise,
        int $versionNumber,
        string $slug,
        ExerciseType $type,
        Difficulty $difficulty,
        string $questionMarkdown,
        string $explanationMarkdown,
        array $options,
        ContentSource $source,
        ContentStatus $status,
        ?User $reviewedBy = null,
        ?\DateTimeImmutable $reviewedAt = null,
        ?string $reviewNote = null,
        \DateTimeImmutable $createdAt = new \DateTimeImmutable(),
        ?string $sampleSolutionMarkdown = null,
    ) {
        $this->id = Uuid::v7();
        $this->exercise = $exercise;
        $this->versionNumber = $versionNumber;
        $this->slug = $slug;
        $this->type = $type;
        $this->difficulty = $difficulty;
        $this->questionMarkdown = $questionMarkdown;
        $this->explanationMarkdown = $explanationMarkdown;
        $this->sampleSolutionMarkdown = $this->normalizeSampleSolution($sampleSolutionMarkdown);
        $this->options = $options;
        $this->source = $source;
        $this->status = $status;
        $this->reviewedBy = $reviewedBy;
        $this->reviewedAt = $reviewedAt;
        $this->reviewNote = $reviewNote;
        $this->createdAt = $createdAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getExercise(): Exercise
    {
        return $this->exercise;
    }

    public function getVersionNumber(): int
    {
        return $this->versionNumber;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): void
    {
        $this->slug = $slug;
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

    public function getSampleSolutionMarkdown(): ?string
    {
        return $this->sampleSolutionMarkdown;
    }

    /**
     * @return list<array{text: string, isCorrect: bool, sortOrder: int}>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * Options prepared for Exercise::syncOptions(), ordered by sort order.
     *
     * @return list<array{text: string, isCorrect: bool}>
     */
    public function getOptionsForSync(): array
    {
        $options = $this->options;
        usort(
            $options,
            static fn (array $left, array $right): int => $left['sortOrder'] <=> $right['sortOrder'],
        );

        return array_map(
            static fn (array $option): array => ['text' => $option['text'], 'isCorrect' => $option['isCorrect']],
            $options,
        );
    }

    public function getSource(): ContentSource
    {
        return $this->source;
    }

    public function getStatus(): ContentStatus
    {
        return $this->status;
    }

    public function setStatus(ContentStatus $status): void
    {
        $this->status = $status;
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

    /**
     * Replaces the content snapshot of a pending revision.
     *
     * @param list<array{text: string, isCorrect: bool, sortOrder: int}> $options
     */
    public function updateSnapshot(
        string $slug,
        ExerciseType $type,
        Difficulty $difficulty,
        string $questionMarkdown,
        string $explanationMarkdown,
        array $options,
        ContentSource $source,
        ?string $sampleSolutionMarkdown = null,
    ): void {
        $this->slug = $slug;
        $this->type = $type;
        $this->difficulty = $difficulty;
        $this->questionMarkdown = $questionMarkdown;
        $this->explanationMarkdown = $explanationMarkdown;
        $this->options = $options;
        $this->source = $source;
        $this->sampleSolutionMarkdown = $this->normalizeSampleSolution($sampleSolutionMarkdown);
    }

    private function normalizeSampleSolution(?string $sampleSolutionMarkdown): ?string
    {
        if (null === $sampleSolutionMarkdown) {
            return null;
        }

        $trimmed = trim($sampleSolutionMarkdown);

        return '' === $trimmed ? null : $trimmed;
    }
}
