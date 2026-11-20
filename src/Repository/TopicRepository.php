<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Profession;
use App\Entity\Topic;
use App\Enum\TopicArea;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Topic>
 */
final class TopicRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Topic::class);
    }

    public function findOneByProfessionAndSlug(Profession $profession, string $slug): ?Topic
    {
        return $this->findOneBy(['profession' => $profession, 'slug' => $slug]);
    }

    /**
     * Findet einen Themenblock über den Slug - muss eindeutig sein.
     */
    public function findOneBySlug(string $slug): ?Topic
    {
        $topics = $this->findBy(['slug' => $slug], ['sortOrder' => 'ASC'], 2);

        if (\count($topics) > 1) {
            throw new \RuntimeException(\sprintf('Topic slug "%s" is not unique. Please pass a unique topic slug.', $slug));
        }

        return $topics[0] ?? null;
    }

    /**
     * @return list<Topic>
     */
    public function findForProfession(Profession $profession): array
    {
        return $this->findBy(
            ['profession' => $profession],
            ['area' => 'ASC', 'sortOrder' => 'ASC', 'title' => 'ASC'],
        );
    }

    /**
     * @return list<Topic>
     */
    public function findForProfessionByArea(Profession $profession, TopicArea $area): array
    {
        return $this->findBy(
            ['profession' => $profession, 'area' => $area->value],
            ['sortOrder' => 'ASC', 'title' => 'ASC'],
        );
    }
}
