<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Lesson;
use App\Entity\Topic;
use App\Enum\ContentStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Lesson>
 */
final class LessonRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Lesson::class);
    }

    public function findOneByTopicAndSlug(Topic $topic, string $slug): ?Lesson
    {
        return $this->findOneBy(['topic' => $topic, 'slug' => $slug]);
    }

    /**
     * @return list<Lesson>
     */
    public function findPublishedByTopic(Topic $topic): array
    {
        return $this->findBy(
            ['topic' => $topic, 'status' => ContentStatus::Published->value],
            ['sortOrder' => 'ASC', 'title' => 'ASC'],
        );
    }
}
