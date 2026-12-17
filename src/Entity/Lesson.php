<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Repository\LessonRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: LessonRepository::class)]
#[ORM\Table(name: 'lesson')]
#[ORM\UniqueConstraint(name: 'uniq_lesson_topic_slug', columns: ['topic_id', 'slug'])]
class Lesson
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Topic::class, inversedBy: 'lessons')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Topic $topic;

    #[ORM\Column(length: 120)]
    private string $slug;

    #[ORM\Column(length: 200)]
    private string $title;

    #[ORM\Column(type: Types::TEXT)]
    private string $bodyMarkdown;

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
    private int $sortOrder = 0;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        Topic $topic,
        string $slug,
        string $title,
        string $bodyMarkdown,
        ContentStatus $status,
        ContentSource $source,
        \DateTimeImmutable $createdAt = new \DateTimeImmutable(),
    ) {
        $this->id = Uuid::v7();
        $this->topic = $topic;
        $this->slug = $slug;
        $this->title = $title;
        $this->bodyMarkdown = $bodyMarkdown;
        $this->status = $status;
        $this->source = $source;
        $this->createdAt = $createdAt;
        $this->updatedAt = $createdAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getTopic(): Topic
    {
        return $this->topic;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getBodyMarkdown(): string
    {
        return $this->bodyMarkdown;
    }

    public function getStatus(): ContentStatus
    {
        return $this->status;
    }

    public function getSource(): ContentSource
    {
        return $this->source;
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

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function setSortOrder(int $sortOrder): void
    {
        $this->sortOrder = $sortOrder;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setStatus(ContentStatus $status): void
    {
        $this->status = $status;
        $this->touch();
    }

    public function setSource(ContentSource $source): void
    {
        $this->source = $source;
    }

    /**
     * Updates the content and marks the lesson as changed.
     *
     * @return bool true when title or body actually changed
     */
    public function updateContent(string $title, string $bodyMarkdown): bool
    {
        if ($this->title === $title && $this->bodyMarkdown === $bodyMarkdown) {
            return false;
        }

        $this->title = $title;
        $this->bodyMarkdown = $bodyMarkdown;
        $this->touch();

        return true;
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
