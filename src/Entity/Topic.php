<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TopicArea;
use App\Repository\TopicRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: TopicRepository::class)]
#[ORM\Table(name: 'topic')]
#[ORM\UniqueConstraint(name: 'uniq_topic_profession_slug', columns: ['profession_id', 'slug'])]
class Topic
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Profession::class, inversedBy: 'topics')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Profession $profession;

    #[ORM\Column(enumType: TopicArea::class)]
    private TopicArea $area;

    #[ORM\Column(length: 100)]
    private string $slug;

    #[ORM\Column(length: 200)]
    private string $title;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(nullable: true)]
    private ?int $lfNumber = null;

    #[ORM\Column]
    private int $sortOrder = 0;

    /**
     * @var Collection<int, Lesson>
     */
    #[ORM\OneToMany(targetEntity: Lesson::class, mappedBy: 'topic')]
    private Collection $lessons;

    public function __construct(Profession $profession, TopicArea $area, string $slug, string $title)
    {
        $this->id = Uuid::v7();
        $this->profession = $profession;
        $this->area = $area;
        $this->slug = $slug;
        $this->title = $title;
        $this->lessons = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getProfession(): Profession
    {
        return $this->profession;
    }

    public function getArea(): TopicArea
    {
        return $this->area;
    }

    public function setArea(TopicArea $area): void
    {
        $this->area = $area;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function getLfNumber(): ?int
    {
        return $this->lfNumber;
    }

    public function setLfNumber(?int $lfNumber): void
    {
        $this->lfNumber = $lfNumber;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function setSortOrder(int $sortOrder): void
    {
        $this->sortOrder = $sortOrder;
    }

    /**
     * @return Collection<int, Lesson>
     */
    public function getLessons(): Collection
    {
        return $this->lessons;
    }
}
