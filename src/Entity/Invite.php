<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\InviteStatus;
use App\Repository\InviteRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: InviteRepository::class)]
#[ORM\Table(name: 'invite')]
#[ORM\UniqueConstraint(name: 'uniq_invite_token_hash', columns: ['token_hash'])]
#[ORM\Index(name: 'idx_invite_invited_by', columns: ['invited_by_id'])]
#[ORM\Index(name: 'idx_invite_learning_group', columns: ['learning_group_id'])]
#[ORM\Index(name: 'idx_invite_email', columns: ['email'])]
class Invite
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(length: 180)]
    private string $email;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $displayName = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $invitedBy;

    #[ORM\ManyToOne(targetEntity: LearningGroup::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?LearningGroup $learningGroup = null;

    #[ORM\Column(length: 64)]
    private string $tokenHash;

    #[ORM\Column(length: 20, enumType: InviteStatus::class)]
    private InviteStatus $status = InviteStatus::Pending;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $acceptedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        string $email,
        User $invitedBy,
        string $tokenHash,
        \DateTimeImmutable $expiresAt,
        ?LearningGroup $learningGroup = null,
        ?string $displayName = null,
        \DateTimeImmutable $createdAt = new \DateTimeImmutable(),
    ) {
        $this->id = Uuid::v7();
        $this->email = mb_strtolower(trim($email));
        $this->invitedBy = $invitedBy;
        $this->tokenHash = $tokenHash;
        $this->expiresAt = $expiresAt;
        $this->learningGroup = $learningGroup;
        $normalizedDisplayName = null !== $displayName ? trim($displayName) : null;
        $this->displayName = '' === $normalizedDisplayName ? null : $normalizedDisplayName;
        $this->createdAt = $createdAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getDisplayName(): ?string
    {
        return $this->displayName;
    }

    public function getInvitedBy(): User
    {
        return $this->invitedBy;
    }

    public function getLearningGroup(): ?LearningGroup
    {
        return $this->learningGroup;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    public function getStatus(): InviteStatus
    {
        return $this->status;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getAcceptedAt(): ?\DateTimeImmutable
    {
        return $this->acceptedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isExpired(?\DateTimeImmutable $now = null): bool
    {
        return InviteStatus::Pending === $this->status && $this->expiresAt <= ($now ?? new \DateTimeImmutable());
    }

    public function accept(\DateTimeImmutable $at = new \DateTimeImmutable()): void
    {
        $this->status = InviteStatus::Accepted;
        $this->acceptedAt = $at;
        $this->anonymize();
    }

    public function revoke(): void
    {
        $this->status = InviteStatus::Revoked;
        $this->anonymize();
    }

    public function expire(): void
    {
        if (InviteStatus::Pending === $this->status) {
            $this->status = InviteStatus::Expired;
            $this->anonymize();
        }
    }

    private function anonymize(): void
    {
        $this->email = 'anonymized@invalid';
        $this->displayName = null;
        $this->learningGroup = null;
    }
}
