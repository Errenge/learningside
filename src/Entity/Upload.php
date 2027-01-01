<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\UploadStatus;
use App\Repository\UploadRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: UploadRepository::class)]
#[ORM\Table(name: 'upload')]
#[ORM\Index(name: 'idx_upload_uploaded_by', columns: ['uploaded_by_id'])]
#[ORM\Index(name: 'idx_upload_assigned_to', columns: ['assigned_to_id'])]
#[ORM\Index(name: 'idx_upload_status', columns: ['status'])]
#[ORM\Index(name: 'idx_upload_profession', columns: ['profession_id'])]
#[ORM\Index(name: 'idx_upload_topic', columns: ['topic_id'])]
class Upload
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $uploadedBy;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $assignedTo = null;

    #[ORM\ManyToOne(targetEntity: Profession::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Profession $profession = null;

    #[ORM\ManyToOne(targetEntity: Topic::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Topic $topic = null;

    #[ORM\Column(length: 255)]
    private string $originalName;

    #[ORM\Column(length: 64)]
    private string $storedPath;

    #[ORM\Column(length: 100)]
    private string $mimeType;

    #[ORM\Column]
    private int $sizeBytes;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    #[ORM\Column(length: 20, enumType: UploadStatus::class)]
    private UploadStatus $status = UploadStatus::New;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $reviewNote = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $rightsConfirmedAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        User $uploadedBy,
        string $originalName,
        string $storedPath,
        string $mimeType,
        int $sizeBytes,
        ?string $note,
        \DateTimeImmutable $rightsConfirmedAt,
        \DateTimeImmutable $createdAt = new \DateTimeImmutable(),
    ) {
        $this->id = Uuid::v7();
        $this->uploadedBy = $uploadedBy;
        $this->originalName = $originalName;
        $this->storedPath = $storedPath;
        $this->mimeType = $mimeType;
        $this->sizeBytes = $sizeBytes;
        $normalizedNote = null !== $note ? trim($note) : null;
        $this->note = '' === $normalizedNote ? null : $normalizedNote;
        $this->rightsConfirmedAt = $rightsConfirmedAt;
        $this->createdAt = $createdAt;
        $this->updatedAt = $createdAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUploadedBy(): User
    {
        return $this->uploadedBy;
    }

    public function getAssignedTo(): ?User
    {
        return $this->assignedTo;
    }

    public function setAssignedTo(?User $assignedTo): void
    {
        $this->assignedTo = $assignedTo;
        $this->touch();
    }

    public function getProfession(): ?Profession
    {
        return $this->profession;
    }

    public function setProfession(?Profession $profession): void
    {
        $this->profession = $profession;
        $this->touch();
    }

    public function getTopic(): ?Topic
    {
        return $this->topic;
    }

    public function setTopic(?Topic $topic): void
    {
        $this->topic = $topic;
        $this->touch();
    }

    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    public function getStoredPath(): string
    {
        return $this->storedPath;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSizeBytes(): int
    {
        return $this->sizeBytes;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getStatus(): UploadStatus
    {
        return $this->status;
    }

    public function setStatus(UploadStatus $status): void
    {
        $this->status = $status;
        $this->touch();
    }

    public function getReviewNote(): ?string
    {
        return $this->reviewNote;
    }

    public function setReviewNote(?string $reviewNote): void
    {
        $normalized = null !== $reviewNote ? trim($reviewNote) : null;
        $this->reviewNote = '' === $normalized ? null : $normalized;
        $this->touch();
    }

    public function getRightsConfirmedAt(): \DateTimeImmutable
    {
        return $this->rightsConfirmedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
