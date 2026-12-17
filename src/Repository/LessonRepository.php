<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Lesson;
use App\Entity\Topic;
use App\Enum\ContentStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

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

    public function findOneById(string $id): ?Lesson
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $this->find($uuid);
    }

    /**
     * @return list<Lesson>
     */
    public function findAllForAdmin(?ContentStatus $status = null): array
    {
        $criteria = null !== $status ? ['status' => $status->value] : [];

        return $this->findBy($criteria, ['updatedAt' => 'DESC', 'title' => 'ASC']);
    }
}
