<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\LearningGroupKind;
use App\Repository\LearningGroupRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: LearningGroupRepository::class)]
#[ORM\Table(name: 'learning_group')]
#[ORM\Index(name: 'idx_learning_group_manager', columns: ['manager_id'])]
class LearningGroup
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $manager;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(length: 20, enumType: LearningGroupKind::class)]
    private LearningGroupKind $kind;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $schoolYear = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $archivedAt = null;

    public function __construct(
        string $name,
        LearningGroupKind $kind,
        User $manager,
        ?string $schoolYear = null,
        \DateTimeImmutable $createdAt = new \DateTimeImmutable(),
    ) {
        $this->id = Uuid::v7();
        $this->name = trim($name);
        $this->kind = $kind;
        $this->manager = $manager;
        $this->setSchoolYear($schoolYear);
        $this->createdAt = $createdAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getManager(): User
    {
        return $this->manager;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = trim($name);
    }

    public function getKind(): LearningGroupKind
    {
        return $this->kind;
    }

    public function setKind(LearningGroupKind $kind): void
    {
        $this->kind = $kind;
    }

    public function getSchoolYear(): ?string
    {
        return $this->schoolYear;
    }

    public function setSchoolYear(?string $schoolYear): void
    {
        $normalized = null !== $schoolYear ? trim($schoolYear) : null;
        $this->schoolYear = '' === $normalized ? null : $normalized;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getArchivedAt(): ?\DateTimeImmutable
    {
        return $this->archivedAt;
    }

    public function isArchived(): bool
    {
        return null !== $this->archivedAt;
    }

    public function archive(\DateTimeImmutable $at = new \DateTimeImmutable()): void
    {
        $this->archivedAt ??= $at;
    }

    public function unarchive(): void
    {
        $this->archivedAt = null;
    }
}
